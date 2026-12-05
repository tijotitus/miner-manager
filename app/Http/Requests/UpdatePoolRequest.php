<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePoolRequest extends FormRequest
{
    /**
     * Runs BEFORE validation: a user who does not own the miner gets a 403
     * and never learns anything from validation errors.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('miner')) ?? false;
    }

    public function rules(): array
    {
        return [
            'pool_url' => ['required', 'string', new StratumUrl],
        ];
    }
}
