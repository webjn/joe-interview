<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CategoryField;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class DynamicAdFieldValidator
{
    /**
     * Check submitted fields for the selected category.
     */
    public function validate(Category $category, array $submittedFields): array
    {
        $categoryFields = $category->fields()
            ->where('metadata->state', 'active')
            ->with('options')
            ->get()
            ->keyBy('attribute');

        $errors = [];

        $this->checkUnknownFields($submittedFields, $categoryFields->keys()->all(), $errors);

        foreach ($categoryFields as $field) {
            $value = Arr::get($submittedFields, $field->attribute);

            if ($value === null) {
                if ($field->is_required) {
                    $errors["fields.{$field->attribute}"][] = "The {$field->name} field is required.";
                }

                continue;
            }

            $this->checkFieldValue($field, $value, $errors);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return Arr::only($submittedFields, $categoryFields->keys()->all());
    }

    /**
     * Reject fields that do not belong to the selected category.
     */
    private function checkUnknownFields(array $submittedFields, array $allowedAttributes, array &$errors): void
    {
        foreach (array_keys($submittedFields) as $attribute) {
            if (! in_array($attribute, $allowedAttributes, true)) {
                $errors["fields.{$attribute}"][] = 'This field does not belong to the selected category.';
            }
        }
    }

    /**
     * Check one field value using the type and options saved from OLX.
     */
    private function checkFieldValue(CategoryField $field, mixed $value, array &$errors): void
    {
        match ($field->type) {
            'enum' => $this->checkChoiceValue($field, $value, $errors),
            'integer' => $this->checkIntegerValue($field, $value, $errors),
            'boolean' => $this->checkBooleanValue($field, $value, $errors),
            default => $this->checkStringValue($field, $value, $errors),
        };
    }

    /**
     * Check that a selected choice exists for this field.
     */
    private function checkChoiceValue(CategoryField $field, mixed $value, array &$errors): void
    {
        $key = "fields.{$field->attribute}";
        $filterType = $field->metadata['filterType'] ?? 'single_choice';
        $isMultipleChoice = $filterType === 'multiple_choice';

        if ($isMultipleChoice && ! is_array($value)) {
            $errors[$key][] = "The {$field->name} field must be a list of choices.";

            return;
        }

        if (! $isMultipleChoice && is_array($value)) {
            $errors[$key][] = "The {$field->name} field must have one choice.";

            return;
        }

        $values = $isMultipleChoice ? $value : [$value];
        $allowedValues = $field->options->pluck('external_value')->map(strval(...))->all();

        foreach ($values as $selectedValue) {
            if (! in_array((string) $selectedValue, $allowedValues, true)) {
                $errors[$key][] = "The selected {$field->name} value is not allowed.";
            }
        }
    }

    /**
     * Check an integer and the optional minimum and maximum sent by OLX.
     */
    private function checkIntegerValue(CategoryField $field, mixed $value, array &$errors): void
    {
        $key = "fields.{$field->attribute}";

        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            $errors[$key][] = "The {$field->name} field must be a whole number.";

            return;
        }

        $this->checkNumberLimits($field, (int) $value, $errors);
    }

    /**
     * Check a true or false value.
     */
    private function checkBooleanValue(CategoryField $field, mixed $value, array &$errors): void
    {
        if (! is_bool($value) && ! in_array($value, [0, 1, '0', '1'], true)) {
            $errors["fields.{$field->attribute}"][] = "The {$field->name} field must be true or false.";
        }
    }

    /**
     * Check a text value and the optional length limits sent by OLX.
     */
    private function checkStringValue(CategoryField $field, mixed $value, array &$errors): void
    {
        $key = "fields.{$field->attribute}";

        if (! is_string($value)) {
            $errors[$key][] = "The {$field->name} field must be text.";

            return;
        }

        $minLength = $field->metadata['minLength'] ?? null;
        $maxLength = $field->metadata['maxLength'] ?? null;

        if ($minLength !== null && mb_strlen($value) < $minLength) {
            $errors[$key][] = "The {$field->name} field is too short.";
        }

        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            $errors[$key][] = "The {$field->name} field is too long.";
        }
    }

    /**
     * Check optional number limits stored in the field metadata.
     */
    private function checkNumberLimits(CategoryField $field, int $value, array &$errors): void
    {
        $key = "fields.{$field->attribute}";
        $minValue = $field->metadata['minValue'] ?? null;
        $maxValue = $field->metadata['maxValue'] ?? null;

        if ($minValue !== null && $value < $minValue) {
            $errors[$key][] = "The {$field->name} field must be at least {$minValue}.";
        }

        if ($maxValue !== null && $value > $maxValue) {
            $errors[$key][] = "The {$field->name} field must not be more than {$maxValue}.";
        }
    }
}
