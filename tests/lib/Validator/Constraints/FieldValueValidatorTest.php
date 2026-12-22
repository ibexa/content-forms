<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\ContentForms\Validator\Constraints;

use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\ContentForms\Data\User\UserUpdateData;
use Ibexa\ContentForms\Validator\Constraints\FieldValue;
use Ibexa\ContentForms\Validator\Constraints\FieldValueValidator;
use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\Core\FieldType\Value;
use Ibexa\Contracts\Core\Repository\FieldType;
use Ibexa\Contracts\Core\Repository\FieldTypeService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\User\User;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormConfigBuilder;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @covers \Ibexa\ContentForms\Validator\Constraints\FieldValueValidator
 */
final class FieldValueValidatorTest extends ConstraintValidatorTestCase
{
    private const EMPTY_FIELD_MESSAGE = "Value for required field definition '%identifier%' with language '%languageCode%' is empty";
    private const EMPTY_NON_TRANSLATABLE_FIELD_MESSAGE = "Value for required field definition '%identifier%' is empty in the main language '%mainLanguageCode%'. The field is not translatable and the '%languageCode%' translation uses the main language value, so fill it in the main language.";

    private const FIELD_IDENTIFIER = 'title';
    private const MAIN_LANGUAGE = 'eng-GB';
    private const TRANSLATION_LANGUAGE = 'pol-PL';

    /** @var FieldType&Stub */
    private $fieldType;

    protected function createValidator(): ConstraintValidatorInterface
    {
        $this->fieldType = $this->createStub(FieldType::class);
        $this->fieldType->method('isEmptyValue')->willReturn(true);
        $this->fieldType->method('validateValue')->willReturn([]);

        $fieldTypeService = $this->createStub(FieldTypeService::class);
        $fieldTypeService->method('getFieldType')->willReturn($this->fieldType);

        return new FieldValueValidator($fieldTypeService);
    }

    public function testSkipsValueOtherThanFieldData(): void
    {
        $this->validator->validate('not field data', new FieldValue());

        $this->assertNoViolation();
    }

    public function testSkipsEmptyValueOfOptionalField(): void
    {
        $this->validator->validate($this->createFieldData(false, true), new FieldValue());

        $this->assertNoViolation();
    }

    public function testReportsErrorsOfFieldTypeValidation(): void
    {
        $this->fieldType = $this->createStub(FieldType::class);
        $this->fieldType->method('isEmptyValue')->willReturn(false);
        $this->fieldType->method('validateValue')->willReturn([
            new ValidationError('Invalid value', null, [], 'text'),
        ]);
        $fieldTypeService = $this->createStub(FieldTypeService::class);
        $fieldTypeService->method('getFieldType')->willReturn($this->fieldType);
        $this->validator = new FieldValueValidator($fieldTypeService);
        $this->validator->initialize($this->context);

        $this->validator->validate($this->createFieldData(true, false), new FieldValue());

        $this->buildViolation('Invalid value')
            ->atPath('property.path.value.text')
            ->assertRaised();
    }

    /**
     * @dataProvider provideRootForTranslationOfNonTranslatableField
     *
     * @param callable(self): mixed $rootFactory
     */
    public function testReportsEmptyNonTranslatableFieldInTranslation(callable $rootFactory): void
    {
        $this->setRoot($rootFactory($this));

        $this->validator->validate($this->createFieldData(true, false), new FieldValue());

        $this->buildViolation(self::EMPTY_NON_TRANSLATABLE_FIELD_MESSAGE)
            ->setParameters([
                '%identifier%' => self::FIELD_IDENTIFIER,
                '%languageCode%' => self::TRANSLATION_LANGUAGE,
                '%mainLanguageCode%' => self::MAIN_LANGUAGE,
            ])
            ->atPath('property.path.value.empty')
            ->assertRaised();
    }

    /**
     * @return iterable<string, array{callable(self): mixed}>
     */
    public static function provideRootForTranslationOfNonTranslatableField(): iterable
    {
        yield 'main language from form options' => [
            static fn (self $test): FormInterface => $test->createRootForm(
                ['languageCode' => self::TRANSLATION_LANGUAGE, 'mainLanguageCode' => self::MAIN_LANGUAGE]
            ),
        ];

        yield 'main language from content update data of form' => [
            static fn (self $test): FormInterface => $test->createRootForm(
                ['languageCode' => self::TRANSLATION_LANGUAGE],
                new ContentUpdateData(['contentDraft' => new Content([
                    'versionInfo' => new VersionInfo(['contentInfo' => self::createContentInfo()]),
                ])])
            ),
        ];

        yield 'main language from user update data of form' => [
            static fn (self $test): FormInterface => $test->createRootForm(
                ['languageCode' => self::TRANSLATION_LANGUAGE],
                new UserUpdateData(['user' => new User([
                    'content' => new Content([
                        'versionInfo' => new VersionInfo(['contentInfo' => self::createContentInfo()]),
                    ]),
                ])])
            ),
        ];

        yield 'main language from content create struct of form' => [
            static fn (self $test): FormInterface => $test->createRootForm(
                ['languageCode' => self::TRANSLATION_LANGUAGE],
                new ContentCreateStruct(['mainLanguageCode' => self::MAIN_LANGUAGE])
            ),
        ];
    }

    /**
     * @dataProvider provideEmptyRequiredFieldCases
     *
     * @param array<string, mixed> $formOptions
     */
    public function testReportsEmptyRequiredField(
        bool $isTranslatable,
        array $formOptions,
        string $expectedLanguageCode
    ): void {
        $this->setRoot($this->createRootForm($formOptions));

        $this->validator->validate($this->createFieldData(true, $isTranslatable), new FieldValue());

        $this->buildViolation(self::EMPTY_FIELD_MESSAGE)
            ->setParameters([
                '%identifier%' => self::FIELD_IDENTIFIER,
                '%languageCode%' => $expectedLanguageCode,
            ])
            ->atPath('property.path.value.empty')
            ->assertRaised();
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>, string}>
     */
    public static function provideEmptyRequiredFieldCases(): iterable
    {
        yield 'translatable field in translation' => [
            true,
            ['languageCode' => self::TRANSLATION_LANGUAGE, 'mainLanguageCode' => self::MAIN_LANGUAGE],
            self::TRANSLATION_LANGUAGE,
        ];

        yield 'non-translatable field in main language' => [
            false,
            ['languageCode' => self::MAIN_LANGUAGE, 'mainLanguageCode' => self::MAIN_LANGUAGE],
            self::MAIN_LANGUAGE,
        ];

        yield 'non-translatable field with unknown main language' => [
            false,
            ['languageCode' => self::TRANSLATION_LANGUAGE],
            self::TRANSLATION_LANGUAGE,
        ];

        yield 'language of field when form has no language option' => [
            false,
            [],
            self::MAIN_LANGUAGE,
        ];

        yield 'language of field when form language option is empty' => [
            true,
            ['languageCode' => '', 'mainLanguageCode' => self::MAIN_LANGUAGE],
            self::MAIN_LANGUAGE,
        ];
    }

    public function testReportsEmptyNonTranslatableFieldWhenRootIsData(): void
    {
        $this->setRoot(new ContentCreateStruct(['mainLanguageCode' => self::MAIN_LANGUAGE]));

        $this->validator->validate(
            $this->createFieldData(true, false, self::TRANSLATION_LANGUAGE),
            new FieldValue()
        );

        $this->buildViolation(self::EMPTY_NON_TRANSLATABLE_FIELD_MESSAGE)
            ->setParameters([
                '%identifier%' => self::FIELD_IDENTIFIER,
                '%languageCode%' => self::TRANSLATION_LANGUAGE,
                '%mainLanguageCode%' => self::MAIN_LANGUAGE,
            ])
            ->atPath('property.path.value.empty')
            ->assertRaised();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return FormInterface<mixed>
     */
    private function createRootForm(
        array $options,
        ?object $data = null
    ): FormInterface {
        $builder = new FormConfigBuilder(
            'root',
            $data !== null ? get_class($data) : null,
            new EventDispatcher(),
            $options
        );
        $builder->setData($data);

        return new Form($builder->getFormConfig());
    }

    private static function createContentInfo(): ContentInfo
    {
        return new ContentInfo(['mainLanguageCode' => self::MAIN_LANGUAGE]);
    }

    private function createFieldData(
        bool $isRequired,
        bool $isTranslatable,
        string $fieldLanguageCode = self::MAIN_LANGUAGE
    ): FieldData {
        return new FieldData([
            'fieldDefinition' => new FieldDefinition([
                'identifier' => self::FIELD_IDENTIFIER,
                'fieldTypeIdentifier' => 'ezstring',
                'isRequired' => $isRequired,
                'isTranslatable' => $isTranslatable,
            ]),
            'field' => new Field([
                'fieldDefIdentifier' => self::FIELD_IDENTIFIER,
                'languageCode' => $fieldLanguageCode,
            ]),
            'value' => $this->createStub(Value::class),
        ]);
    }
}
