<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DynamicAdFieldValidator
{
    /**
     * Build the validation rules for one category's dynamic fields.
     */
    public function rules(Category $category): array
    {
        $rules = [];

        foreach ($category->fields as $field) {
            $key = $this->errorKey($field);
            $rules[$key] = $this->rulesForField($field);

            if ($this->isMultipleChoice($field)) {
                $rules["{$key}.*"] = ['string', Rule::in($this->allowedValues($field))];
            }
        }

        return $rules;
    }

    /**
     * Human-readable names so messages read "The Year field is required."
     */
    public function attributes(Category $category): array
    {
        $attributes = [];

        foreach ($category->fields as $field) {
            $attributes[$this->errorKey($field)] = $field->name;
        }

        return $attributes;
    }

    /**
     * Checks that plain rules cannot express: unknown fields, and choices that
     * depend on a parent choice.
     */
    public function validateDependencies(Category $category, array $submittedFields, Validator $validator): void
    {
        $allowed = $category->fields->pluck('attribute')->all();

        foreach (array_keys($submittedFields) as $attribute) {
            if (! in_array($attribute, $allowed, true)) {
                $validator->errors()->add(
                    "fields.{$attribute}",
                    'This field does not belong to the selected category.',
                );
            }
        }

        foreach ($category->fields as $field) {
            if ($field->type !== 'enum') {
                continue;
            }

            $value = Arr::get($submittedFields, $field->attribute);

            if ($value === null) {
                continue;
            }

            foreach ((array) $value as $selectedValue) {
                if (is_scalar($selectedValue)) {
                    $this->checkParentChoice($category, $field, (string) $selectedValue, $submittedFields, $validator);
                }
            }
        }
    }

    /**
     * It now resolves the field that actually OWNS the parent option and checks
     * that specific attribute's submitted value, so an unrelated field holding a
     * lookalike string proves nothing.
     */
    private function checkParentChoice(
        Category $category,
        CategoryField $field,
        string $selectedValue,
        array $submittedFields,
        Validator $validator,
    ): void {
        $option = $field->options->firstWhere('external_value', $selectedValue);

        if ($option === null || $option->parent_external_value === null) {
            return;
        }

        $parentField = $this->parentFieldFor($category, $field, $option);

        // The synced data does not tell us which field owns this parent value, so
        // there is nothing to verify against. Skipping beats rejecting an
        // otherwise valid ad because of a gap in the imported data.
        if ($parentField === null) {
            return;
        }

        $submittedParent = array_map(
            strval(...),
            array_filter((array) Arr::get($submittedFields, $parentField->attribute, []), is_scalar(...)),
        );

        if (in_array($option->parent_external_value, $submittedParent, true)) {
            return;
        }

        $validator->errors()->add(
            $this->errorKey($field),
            "The selected {$field->name} value does not belong to the selected {$parentField->name}.",
        );
    }

    /**
     * Find the field in this category that owns the parent choice.
     */
    private function parentFieldFor(Category $category, CategoryField $field, CategoryFieldOption $option): ?CategoryField
    {
        return $category->fields
            ->first(fn (CategoryField $candidate): bool => $candidate->id !== $field->id
                && $candidate->options->contains('external_value', $option->parent_external_value));
    }

    /**
     * Turn one stored field definition into Laravel validation rules.
     */
    private function rulesForField(CategoryField $field): array
    {
        $base = [$field->is_required ? 'required' : 'nullable'];
        $metadata = $field->metadata ?? [];

        return match ($field->type) {
            'enum' => $this->isMultipleChoice($field)
                ? [...$base, 'array']
                : [...$base, 'string', Rule::in($this->allowedValues($field))],

            'integer' => [
                ...$base,
                'integer',
                ...$this->boundRules($metadata, 'minValue', 'maxValue'),
            ],

            // Fix: OLX returns `float` for fields such as price. The old default
            // branch treated any unrecognised type as text, so a legitimate
            // decimal would have been rejected with "must be text".
            'float' => [
                ...$base,
                'numeric',
                ...$this->boundRules($metadata, 'minValue', 'maxValue'),
            ],

            'boolean' => [...$base, 'boolean'],

            default => [
                ...$base,
                'string',
                ...$this->boundRules($metadata, 'minLength', 'maxLength'),
            ],
        };
    }

    /**
     * Translate the optional limits OLX sends into min/max rules.
     */
    private function boundRules(array $metadata, string $minKey, string $maxKey): array
    {
        $rules = [];

        if (($min = Arr::get($metadata, $minKey)) !== null) {
            $rules[] = "min:{$min}";
        }

        if (($max = Arr::get($metadata, $maxKey)) !== null) {
            $rules[] = "max:{$max}";
        }

        return $rules;
    }

    /**
     * The choice values a client is allowed to submit for this field.
     */
    private function allowedValues(CategoryField $field): array
    {
        return $field->options->pluck('external_value')->map(strval(...))->all();
    }

    private function isMultipleChoice(CategoryField $field): bool
    {
        return ($field->metadata['filterType'] ?? 'single_choice') === 'multiple_choice';
    }

    private function errorKey(CategoryField $field): string
    {
        return "fields.{$field->attribute}";
    }
}
