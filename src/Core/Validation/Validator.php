<?php

declare(strict_types=1);

namespace App\Core\Validation;

use App\Core\Http\ValidationException;
use App\Shared\Uuid;
use BackedEnum;
use DateTimeImmutable;
use LogicException;

/**
 * Valide des données à partir de règles déclarées dans les classes *Schema des modules.
 *
 *   ['email' => ['nullable', 'email', 'max:190'], 'type' => ['required', 'enum:' . TypeLead::class]]
 *
 * Retourne uniquement les champs déclarés (les champs inconnus sont ignorés),
 * avec les chaînes nettoyées des espaces et les champs vides convertis en null.
 *
 * Règles : required, nullable, string, int, bool, email, phone, date, datetime, uuid, uuids, max:n, min:n,
 *          in:a,b,c, enum:Classe, regex:/motif/
 *
 * « datetime » : date et heure (champ <input type="datetime-local"> : « 2026-11-20T09:30 », secondes facultatives,
 * « T » ou espace), normalisée en « AAAA-MM-JJ HH:MM:SS » (format DATETIME de MySQL).
 *
 * « uuids » : liste d'identifiants (cases à cocher name="x[]"), dédoublonnée, en minuscules.
 */
final class Validator
{
    /**
     * @param array<string, mixed>        $input
     * @param array<string, list<string>> $rules
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, array $rules): array
    {
        $clean = [];
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $input[$field] ?? null;

            if (is_string($value)) {
                $value = trim($value);
            }

            if ($value === '' || $value === []) {
                $value = null;
            }

            if ($value === null) {
                if (in_array('required', $fieldRules, true)) {
                    $errors[$field] = 'Ce champ est obligatoire.';
                }
                $clean[$field] = null;
                continue;
            }

            foreach ($fieldRules as $rule) {
                $parts = explode(':', $rule, 2);
                $result = $this->apply($parts[0], $parts[1] ?? null, $value);

                if (is_string($result)) {
                    $errors[$field] = $result;
                    continue 2;
                }

                $value = $result->value;
            }

            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $clean;
    }

    /**
     * @return Valid|string la valeur (éventuellement convertie) ou le message d'erreur
     */
    private function apply(string $rule, ?string $argument, mixed $value): Valid|string
    {
        return match ($rule) {
            'required', 'nullable' => new Valid($value),
            'string' => is_string($value) ? new Valid($value) : 'Texte attendu.',
            'int' => $this->toInt($value),
            'bool' => $this->toBool($value),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? new Valid(mb_strtolower($value))
                : 'Adresse e-mail invalide.',
            'phone' => is_string($value) && preg_match('/^\+?[0-9][0-9 .\-]{6,18}[0-9]$/', $value) === 1
                ? new Valid(preg_replace('/[ .\-]/', '', $value))
                : 'Numéro de téléphone invalide.',
            'date' => $this->toDate($value),
            'datetime' => $this->toDateTime($value),
            'uuid' => is_string($value) && Uuid::isValid(strtolower($value))
                ? new Valid(strtolower($value))
                : 'Identifiant invalide.',
            'uuids' => $this->toUuidList($value),
            // Sur un texte : longueur ; sur un nombre (après la règle « int ») : valeur
            'max' => $this->length($value) <= (int) $argument
                ? new Valid($value)
                : (is_int($value) ? sprintf('%s maximum.', number_format((int) $argument, 0, ',', ' ')) : sprintf('%d caractères maximum.', (int) $argument)),
            'min' => $this->length($value) >= (int) $argument
                ? new Valid($value)
                : (is_int($value) ? sprintf('%s minimum.', number_format((int) $argument, 0, ',', ' ')) : sprintf('%d caractères minimum.', (int) $argument)),
            'in' => in_array((string) $value, explode(',', (string) $argument), true)
                ? new Valid($value)
                : 'Valeur non autorisée.',
            'enum' => $this->toEnum((string) $argument, $value),
            'regex' => is_string($value) && preg_match((string) $argument, $value) === 1
                ? new Valid($value)
                : 'Format invalide.',
            default => throw new LogicException(sprintf('Règle de validation inconnue : %s', $rule)),
        };
    }

    private function length(mixed $value): int
    {
        return is_string($value) ? mb_strlen($value) : (is_int($value) ? $value : 0);
    }

    private function toInt(mixed $value): Valid|string
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);

        return $int === false ? 'Nombre entier attendu.' : new Valid($int);
    }

    private function toBool(mixed $value): Valid|string
    {
        $bool = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $bool === null ? 'Valeur oui/non attendue.' : new Valid($bool);
    }

    private function toDate(mixed $value): Valid|string
    {
        if (!is_string($value)) {
            return 'Date invalide (format AAAA-MM-JJ).';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value
            ? new Valid($value)
            : 'Date invalide (format AAAA-MM-JJ).';
    }

    private function toDateTime(mixed $value): Valid|string
    {
        $message = 'Date et heure invalides (format AAAA-MM-JJ HH:MM).';

        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $value) !== 1) {
            return $message;
        }

        $normalized = str_replace('T', ' ', $value) . (strlen($value) === 16 ? ':00' : '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $normalized);

        return $date !== false && $date->format('Y-m-d H:i:s') === $normalized ? new Valid($normalized) : $message;
    }

    private function toUuidList(mixed $value): Valid|string
    {
        if (!is_array($value) || !array_is_list($value)) {
            return 'Liste d\'identifiants attendue.';
        }

        $ids = [];

        foreach ($value as $item) {
            $id = is_string($item) ? strtolower(trim($item)) : '';

            if (!Uuid::isValid($id)) {
                return 'Identifiant invalide.';
            }

            $ids[$id] = $id;
        }

        return new Valid(array_values($ids));
    }

    private function toEnum(string $class, mixed $value): Valid|string
    {
        if (!is_subclass_of($class, BackedEnum::class)) {
            throw new LogicException(sprintf('%s n\'est pas une énumération.', $class));
        }

        $case = is_string($value) || is_int($value) ? $class::tryFrom($value) : null;

        return $case === null ? 'Valeur non autorisée.' : new Valid($case);
    }
}
