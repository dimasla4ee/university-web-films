<?php

declare(strict_types=1);

namespace Filmoteka\Application\Service;

use Filmoteka\Application\Exception\ValidationException;

/**
 * Небольшой набор серверных валидаторов.
 *
 * Все правила выполняются на сервере: клиентская проверка — только удобство,
 * обойти её можно, поэтому никогда не считается защитой.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public function required(string $field, string $label): self
    {
        $value = $this->value($field);
        if ($value === null || (is_string($value) && trim($value) === '')) {
            $this->errors[$field] = sprintf('Поле «%s» обязательно', $label);
        }

        return $this;
    }

    public function stringLength(string $field, string $label, int $min, int $max): self
    {
        $value = $this->value($field);
        if ($value === null || !is_string($value)) {
            return $this;
        }
        $length = mb_strlen(trim($value));
        if ($length < $min || $length > $max) {
            $this->errors[$field] = sprintf('Поле «%s» должно содержать от %d до %d символов', $label, $min, $max);
        }

        return $this;
    }

    public function intRange(string $field, string $label, int $min, int $max): self
    {
        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!is_numeric($value) || (int) $value != $value) {
            $this->errors[$field] = sprintf('Поле «%s» должно быть целым числом', $label);

            return $this;
        }
        $int = (int) $value;
        if ($int < $min || $int > $max) {
            $this->errors[$field] = sprintf('Поле «%s» должно быть в диапазоне %d–%d', $label, $min, $max);
        }

        return $this;
    }

    public function email(string $field, string $label): self
    {
        $value = $this->value($field);
        if ($value === null || !is_string($value) || $value === '') {
            return $this;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false || mb_strlen($value) > 190) {
            $this->errors[$field] = sprintf('Поле «%s» должно содержать корректный e-mail', $label);
        }

        return $this;
    }

    public function pattern(string $field, string $label, string $regex, string $hint): self
    {
        $value = $this->value($field);
        if ($value === null || !is_string($value) || $value === '') {
            return $this;
        }
        if (preg_match($regex, $value) !== 1) {
            $this->errors[$field] = sprintf('Поле «%s» %s', $label, $hint);
        }

        return $this;
    }

    public function inList(string $field, string $label, array $allowed): self
    {
        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!in_array($value, $allowed, true)) {
            $this->errors[$field] = sprintf(
                'Поле «%s» должно принимать одно из значений: %s',
                $label,
                implode(', ', $allowed)
            );
        }

        return $this;
    }

    public function custom(string $field, bool $condition, string $message): self
    {
        if (!$condition) {
            $this->errors[$field] = $message;
        }

        return $this;
    }

    public function failIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    private function value(string $field): mixed
    {
        return $this->data[$field] ?? null;
    }
}
