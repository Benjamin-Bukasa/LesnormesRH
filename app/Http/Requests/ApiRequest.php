<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Validation stricte : tout champ non déclaré est refusé (QA-03). */
abstract class ApiRequest extends FormRequest
{
    /** Les noms sont repris dans nos emails : ni lien ni retour à la ligne, sinon l'inscription publique servirait à du hameçonnage. */
    protected const PLAIN_NAME = 'not_regex:~[\p{C}<>/@]|www\.|\.\p{L}{2,}~iu';

    protected const PLAIN_COMPANY = 'not_regex:~[\p{C}<>]|://|www\.~iu';

    /** « : » est réservé aux références des paiements en ligne. */
    protected const PAYMENT_REFERENCE = ['string', 'min:3', 'max:150', 'regex:/^[^:\p{C}]+$/uD'];

    abstract public function rules(): array;

    /** Champs à mettre en minuscules et sans espaces autour. */
    protected array $normalize = ['email', 'slug', 'contact_email'];

    protected function prepareForValidation(): void
    {
        foreach ($this->normalize as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtolower(trim($this->input($field)))]);
            }
        }
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // PostgreSQL refuse l'octet nul et l'UTF-8 invalide : une erreur 422 vaut mieux qu'une erreur 500.
            foreach ($this->all() as $field => $value) {
                if (is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8'))) {
                    $validator->errors()->add((string) $field, 'Caractères non autorisés.');
                }
            }
            $allowed = array_keys($this->rules());
            foreach (array_diff(array_keys($this->all()), $allowed) as $field) {
                $validator->errors()->add((string) $field, 'Champ non autorisé. Champs acceptés : '.(implode(', ', $allowed) ?: 'aucun').'.');
            }
        }];
    }

    /** Pour une modification partielle : un corps vide est refusé. */
    protected function requireOne(): Closure
    {
        return function (Validator $validator) {
            if ($this->all() === []) {
                $validator->errors()->add('body', 'Renseignez au moins un champ à modifier.');
            }
        };
    }

    protected function newPassword(string $confirmation = 'password_confirmation'): array
    {
        ['min' => $min, 'max' => $max] = config('lesnormes.password');

        return ['required', 'string', Password::min($min)->max($max), "same:$confirmation"];
    }

    protected function currentPassword(): array
    {
        return ['required', 'string', 'max:128'];
    }

    protected function token(): array
    {
        return ['required', 'string', 'max:255'];
    }

    protected function name(string $presence = 'required'): array
    {
        return [$presence, 'string', 'min:2', 'max:100', self::PLAIN_NAME];
    }
}
