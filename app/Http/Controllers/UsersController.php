<?php

namespace AbuseIO\Http\Controllers;

use AbuseIO\Http\Requests\UserFormRequest;
use AbuseIO\Models\Account;
use AbuseIO\Models\Role;
use AbuseIO\Models\User;
use AbuseIO\Traits\Api;
use AbuseIO\Transformers\UserTransformer;
use Config;
use Form;
use Illuminate\Http\Request;
use League\Fractal\Manager;
use Redirect;
use yajra\Datatables\Datatables;

/**
 * Class UsersController.
 */
class UsersController extends Controller
{
    use Api;

    /**
     * UsersController constructor.
     *
     * @param Manager $fractal
     * @param Request $request
     */
    public function __construct(Manager $fractal, Request $request)
    {
        parent::__construct();
        $this->apiInit($fractal, $request);
        $this->middleware(\AbuseIO\Http\Middleware\CheckSystemAccount::class, ['only' => ['create', 'store']]);
        $this->middleware(\AbuseIO\Http\Middleware\CheckAccount::class.':User', ['except' => ['index', 'create', 'store', 'apiIndex', 'apiStore', 'apiShow', 'apiUpdate', 'apiDestroy']]);
    }

    /**
     * Process datatables ajax request.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function search()
    {
        $auth_account = $this->auth_user->account;

        $users = User::select('users.*', 'accounts.name as account_name')
            ->leftJoin('accounts', 'accounts.id', '=', 'users.account_id');

        if (!$auth_account->isSystemAccount()) {
            $users = $users->where('accounts.id', '=', $auth_account->id);
        }

        return Datatables::of($users)
            ->addColumn(
                'actions',
                function ($user) {
                    $deleteAction = route('admin.users.destroy', $user->id);
                    $actions = '<form method="POST" action="'.$deleteAction.'" class="form-inline">'.csrf_field().method_field('DELETE');
                    $actions .= ' <a href="users/'.$user->id.
                        '" class="btn btn-sm btn-primary"><i class="fa fa-eye"></i> '.
                        trans('misc.button.show').'</a> ';
                    $actions .= ' <a href="users/'.$user->id.
                        '/edit" class="btn btn-sm btn-primary"><i class="fa fa-pencil"></i> '.
                        trans('misc.button.edit').'</a> ';
                    if ($user->disabled) {
                        $actions .= ' <a href="users/'.$user->id.
                            '/enable" class="btn btn-sm btn-success"><i class="fa fa-check-circle"></i> '.
                            trans('misc.button.enable').'</a> ';
                    } else {
                        $actions .= ' <a href="users/'.$user->id.
                            '/disable" class="btn btn-sm btn-warning"><i class="fa fa-ban"></i> '.
                            trans('misc.button.disable').'</a> ';
                    }
                    $disabled = ($user->id == 1) ? ' disabled' : '';
                    $actions .= '<button type="submit" class="btn btn-sm btn-danger'.$disabled.'"><i class="fa fa-trash"></i> '.
                        trans('misc.button.delete').'</button>';
                    $actions .= '</form>';

                    return $actions;
                }
            )
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $users = User::paginate(10);

        return view('users.index')
            ->with('users', $users)
            ->with('auth_user', $this->auth_user);
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function apiIndex()
    {
        $users = User::all();

        return $this->respondWithCollection($users, new UserTransformer());
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $accounts = Account::pluck('name', 'id');
        $roles = Role::pluck('name', 'id');

        $locales = [];
        foreach (Config::get('app.locales') as $locale => $locale_data) {
            $locales[$locale] = $locale_data[0];
        }

        return view('users.create')
            ->with('account_selection', $accounts)
            ->with('selected', null)
            ->with('locale_selection', $locales)
            ->with('locale_selected', null)
            ->with('disabled_checked', 0)
            ->with('roles', $roles)
            ->with('selected_roles', null)
            ->with('auth_user', $this->auth_user);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param UserFormRequest $userForm
     *
     * @return \Illuminate\Http\Response
     */
    public function store(UserFormRequest $userForm)
    {
        $userData = $userForm->all();

        // update data for the create method
        if (gettype($userData['disabled']) == 'string') {
            $userData['disabled'] = ($userData['disabled'] == 'true');
        }

        $user = User::create($userData);

        // link the roles to the user
        $roles = $userForm->get('roles');

        if ($roles != null) {
            $user->roles()->sync($roles);
        }

        return Redirect::route('admin.users.index')
            ->with('message', 'User has been created');
    }

    /**
     * Display the specified resource.
     *
     * @param User $user
     *
     * @return \Illuminate\Http\Response
     */
    public function show(User $user)
    {
        $data = $this->handleShow($user);
        $user = $data['user'];
        $account = $data['account'];

        $locale = Config::get('app.locales');

        return view('users.show')
            ->with('account', $account)
            ->with('user', $user)
            ->with('roles', $user->roles)
            ->with('language', $locale[$user->locale][0])
            ->with('auth_user', $this->auth_user);
    }

    /**
     * retrieve the necessary data for the show and apiShow functions.
     *
     * @param User $user
     *
     * @return array
     */
    private function handleShow(User $user)
    {
        return [
            'user'    => $user,
            'account' => $user->account,
        ];
    }

    /**
     * @param User $user
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function apiShow(User $user)
    {
        $data = $this->handleShow($user);

        return $this->respondWithItem($data['user'], new UserTransformer());
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param User $user
     *
     * @return \Illuminate\Http\Response
     */
    public function edit(User $user)
    {
        $accounts = Account::pluck('name', 'id');
        $roles = Role::pluck('name', 'id');
        $selected_roles = $user->roles->pluck('id')->toArray();

        // rewrite role ids as ints
        foreach ($selected_roles as &$role) {
            $role = intval($role);
        }

        $locales = [];
        foreach (Config::get('app.locales') as $locale => $locale_data) {
            $locales[$locale] = $locale_data[0];
        }

        return view('users.edit')
            ->with('user', $user)
            ->with('account_selection', $accounts)
            ->with('selected', $user->account_id)
            ->with('locale_selection', $locales)
            ->with('locale_selected', null)
            ->with('disabled_checked', $user->disabled)
            ->with('roles', $roles)
            ->with('selected_roles', $selected_roles)
            ->with('auth_user', $this->auth_user);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UserFormRequest $userForm
     * @param User            $user
     *
     * @return \Illuminate\Http\Response
     */
    public function update(UserFormRequest $userForm, User $user)
    {
        // only admins may edit an admin user
        if (!$this->auth_user->hasRole('admin') && $user->hasRole('admin')) {
            return Redirect::route('admin.users.show', $user->id)
                ->with('message', 'You do not have the required permissions for this change.');
        }

        $userData = $userForm->all();

        // tenants may not move users to another account
        if (!$this->auth_user->account->isSystemAccount()) {
            $userData['account_id'] = $user->account_id;
        }

        // massage data
        if (gettype($userData['disabled']) == 'string') {
            $userData['disabled'] = ($userData['disabled'] == 'true');
        }

        if (empty($userData['password'])) {
            unset($userData['password']);
        }

        // update the user with the data
        $user->update($userData);

        // link the roles to the user
        // only admins may change roles
        if ($this->auth_user->hasRole('admin')) {
            $user->roles()->sync($userForm->get('roles') ?? []);
        }

        return Redirect::route('admin.users.show', $user->id)
            ->with('message', 'User has been updated.');
    }

    /**
     * Enable the user.
     *
     * @param User $user
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function enable(User $user)
    {
        if (!$user->mayEnable($this->auth_user)) {
            return Redirect::route('admin.users.index')
                ->with('message', 'User is not authorized to enable user "'.$user->fullName().'"');
        }

        $user->disabled = false;
        $user->save();

        return Redirect::route('admin.users.index')
            ->with('message', 'User "'.$user->fullName().'" has been enabled');
    }

    /**
     * Disable the user.
     *
     * @param User $user
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function disable(User $user)
    {
        if (!$user->mayDisable($this->auth_user)) {
            return Redirect::route('admin.users.index')
                ->with('message', 'User is not authorized to disable user "'.$user->fullName().'"');
        }

        $user->disabled = true;
        $user->save();

        return Redirect::route('admin.users.index')
            ->with('message', 'User "'.$user->fullName().'" has been disabled');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param User $user
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(User $user)
    {
        // Do not allow our own user to be destroyed.
        if ($user->is($this->auth_user)) {
            return Redirect::back()
                ->with('message', 'Not allowed to delete current.');
        }

        $user->delete();

        return Redirect::route('admin.users.index')
            ->with('message', 'User has been deleted.');
    }
}
