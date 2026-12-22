<?php

namespace AbuseIO\Http\Requests;

use AbuseIO\Models\Domain;
use AbuseIO\Traits\Api;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Class DomainFormRequest.
 */
class DomainFormRequest extends Request
{
    use Api;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = $this->modelRules();
        $user = Auth::user();

        // tenants may only use contacts of their own account
        if (isset($rules['contact_id']) && $user && !$user->account->isSystemAccount()) {
            $rules['contact_id'] = [
                'required',
                'integer',
                Rule::exists('contacts', 'id')->where('account_id', $user->account->id),
            ];
        }

        return $rules;
    }

    /**
     * The default rules of the model.
     *
     * @return array
     */
    protected function modelRules()
    {
        switch ($this->method()) {
            case 'GET':
                break;
            case 'DELETE':
                break;
            case 'POST':
                return Domain::createRules();
            case 'PUT':
                return Domain::updateRules($this);
            case 'PATCH':
                return Domain::updateRules($this);
            default:
                break;
        }

        return [];
    }
}
