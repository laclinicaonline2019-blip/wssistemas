<?php

namespace App\Modules\Platform\Http\Requests;

use App\Core\Security\PasswordRules;
use App\Core\Validation\Cnpj;
use App\Modules\Billing\Models\Subscription;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Contratação online: dados da clínica, do administrador e aceite dos termos (com proteção contra robôs). */
class SignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'document' => preg_replace('/\D/', '', (string) $this->input('document')),
            'phone' => preg_replace('/\D/', '', (string) $this->input('phone')),
            'admin_email' => mb_strtolower(trim((string) $this->input('admin_email'))),
            'state' => $this->filled('state') ? mb_strtoupper(trim((string) $this->input('state'))) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::exists('saas_plans', 'code')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'legal_name' => ['required', 'string', 'max:200'],
            'trade_name' => ['required', 'string', 'max:200'],
            'document' => ['required', new Cnpj, Rule::unique('companies', 'document')->whereNull('deleted_at')],
            'phone' => ['required', 'digits_between:10,11'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'size:2'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'admin_password' => ['required', 'confirmed', PasswordRules::default()],
            'accept_terms' => ['accepted'],
            // Armadilhas para robôs: campo invisível e tempo mínimo de preenchimento.
            'website' => ['nullable', 'max:0'],
            'form_token' => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            try {
                $issued = (int) Crypt::decryptString((string) $this->input('form_token'));
            } catch (DecryptException) {
                $issued = 0;
            }

            $elapsed = now()->timestamp - $issued;
            if ($issued === 0 || $elapsed < (int) config('wsfacilitsaude.signup.min_seconds', 3) || $elapsed > 86400) {
                $v->errors()->add('form_token', 'Não foi possível validar o formulário. Recarregue a página e tente novamente.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'document.unique' => 'Este CNPJ já possui cadastro. Entre com seu usuário ou fale com o suporte.',
            'admin_email.unique' => 'Este e-mail já está em uso. Entre com seu usuário ou use outro e-mail.',
            'accept_terms.accepted' => 'É preciso aceitar os Termos de Uso e a Política de Privacidade.',
            'website.max' => 'Não foi possível validar o formulário.',
            'phone.digits_between' => 'Informe o telefone com DDD.',
        ];
    }

    public function attributes(): array
    {
        return [
            'plan' => 'plano', 'cycle' => 'forma de pagamento', 'legal_name' => 'razão social', 'trade_name' => 'nome da clínica',
            'document' => 'CNPJ', 'phone' => 'telefone', 'city' => 'cidade', 'state' => 'UF',
            'admin_name' => 'seu nome', 'admin_email' => 'e-mail', 'admin_password' => 'senha',
        ];
    }
}
