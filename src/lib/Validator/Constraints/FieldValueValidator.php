<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\ContentForms\Validator\Constraints;

use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\ContentForms\Data\User\UserUpdateData;
use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\Core\FieldType\Value;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Contracts\Core\Repository\Values\ValueObject;
use Ibexa\Core\Repository\Validator\EmptyRequiredFieldValidationErrorFactory;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Util\PropertyPath;

/**
 * Base class for field value validators.
 */
class FieldValueValidator extends FieldTypeValidator
{
    /**
     * @param FieldData $value
     * @param Constraint $constraint
     *
     * @throws NotFoundException
     */
    public function validate(
        $value,
        Constraint $constraint
    ): void {
        if (!$value instanceof FieldData) {
            return;
        }

        $fieldValue = $this->getFieldValue($value);

        $fieldTypeIdentifier = $this->getFieldTypeIdentifier($value);
        $fieldDefinition = $this->getFieldDefinition($value);
        $fieldType = $this->fieldTypeService->getFieldType($fieldTypeIdentifier);

        if ($fieldDefinition->isRequired && ($fieldValue === null || $fieldType->isEmptyValue($fieldValue))) {
            $validationErrors = [
                EmptyRequiredFieldValidationErrorFactory::create(
                    $fieldDefinition,
                    $this->resolveLanguageCode($value),
                    $this->resolveMainLanguageCode()
                ),
            ];
        } elseif ($fieldValue !== null) {
            $validationErrors = $fieldType->validateValue($fieldDefinition, $fieldValue);
        } else {
            $validationErrors = [];
        }

        $this->processValidationErrors($validationErrors);
    }

    /**
     * Returns the language being edited in the form.
     *
     * A non-translatable field edited in a translation holds the field of the main language,
     * so the language of the form takes precedence over the language of the field.
     */
    private function resolveLanguageCode(FieldData $value): string
    {
        return $this->getRootFormOption('languageCode') ?? $value->field->languageCode;
    }

    private function getRootFormOption(string $name): ?string
    {
        $root = $this->context->getRoot();
        if (!$root instanceof FormInterface || !$root->getConfig()->hasOption($name)) {
            return null;
        }

        $option = $root->getConfig()->getOption($name);

        return is_string($option) && $option !== '' ? $option : null;
    }

    /**
     * Returns the main language of the Content item the validated form is built for.
     */
    private function resolveMainLanguageCode(): ?string
    {
        $mainLanguageCode = $this->getRootFormOption('mainLanguageCode');
        if ($mainLanguageCode !== null) {
            return $mainLanguageCode;
        }

        $root = $this->context->getRoot();
        $data = $root instanceof FormInterface ? $root->getData() : $root;

        if ($data instanceof ContentUpdateData) {
            return $data->contentDraft->contentInfo->mainLanguageCode;
        }

        if ($data instanceof UserUpdateData) {
            return $data->user->contentInfo->mainLanguageCode;
        }

        if ($data instanceof ContentCreateStruct) {
            return $data->mainLanguageCode;
        }

        return null;
    }

    /**
     * Returns the field value to validate.
     */
    protected function getFieldValue(FieldData $value): ?Value
    {
        return $value->value;
    }

    /**
     * Returns the field definition $value refers to.
     * FieldDefinition object is needed to validate field value against field settings.
     */
    protected function getFieldDefinition(FieldData $value): FieldDefinition
    {
        return $value->fieldDefinition;
    }

    /**
     * Returns the fieldTypeIdentifier for the field value to validate.
     *
     * @param FieldData|ValueObject $value fieldData ValueObject holding the field value to validate
     *
     * @return string
     */
    protected function getFieldTypeIdentifier(ValueObject $value): string
    {
        return $value->fieldDefinition->fieldTypeIdentifier;
    }

    protected function generatePropertyPath(
        $errorIndex,
        $errorTarget
    ): string {
        $basePath = 'value';

        return $errorTarget === null
            ? $basePath
            : PropertyPath::append($basePath, $errorTarget);
    }
}

class_alias(FieldValueValidator::class, 'EzSystems\EzPlatformContentForms\Validator\Constraints\FieldValueValidator');
