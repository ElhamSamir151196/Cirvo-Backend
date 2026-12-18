<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\DTOs\RegisterCompanyData;
use App\Modules\Organization\Enums\ExpectedStudents;
use App\Shared\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** "Register your company" screen. */
final class RegisterCompanyRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'min:2', 'max:150'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => [...$this->phoneRules(), Rule::unique('users', 'phone')],
            ...$this->countryCodeRules(),
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'expected_students' => ['required', Rule::enum(ExpectedStudents::class)],
            'accept_terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_name' => __('api.attributes.company_name'),
            'expected_students' => __('api.attributes.expected_students'),
            'accept_terms' => __('api.attributes.accept_terms'),
        ];
    }

    public function toDto(): RegisterCompanyData
    {
        return new RegisterCompanyData(
            companyName: trim($this->string('company_name')->toString()),
            adminName: trim($this->string('name')->toString()),
            phone: $this->string('phone')->toString(),
            password: $this->string('password')->toString(),
            expectedStudents: $this->enum('expected_students', ExpectedStudents::class),
            locale: app()->getLocale(),
        );
    }
}
