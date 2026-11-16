<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\CreateSupportTicketData;
use App\Domain\Support\SupportTicketCategoryKey;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportTicketCreationValidator
{
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly SupportConfiguration $supportConfig,
    ) {}

    /**
     * Validate support ticket input away from Livewire so the public component stays thin.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function validate(CreateSupportTicketData $data): void
    {
        $validator = $this->validationFactory->make($this->payload($data), [
            'category' => [
                'required',
                'string',
                Rule::in($this->publicCategoryValues()),
            ],
            'subject' => ['required', 'string', 'min:5', 'max:255'],
            'messageBody' => ['required', 'string', 'min:10', 'max:5000'],
            'contactEmail' => ['nullable', 'email', 'max:255'],
            'gamePositionX' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'gamePositionY' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'gamePositionZ' => ['nullable', 'integer', 'min:0', 'max:15'],
            'attachmentFiles' => ['array', 'max:'.$this->supportConfig->attachmentMaxFiles()],
            'attachmentFiles.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'max:'.$this->supportConfig->attachmentMaxFileSizeKilobytes(),
            ],
        ], $this->messages(), [
            'category' => __('Category'), 'subject' => __('Subject'), 'messageBody' => __('Message'),
            'contactEmail' => __('Contact Email'), 'gamePositionX' => 'X', 'gamePositionY' => 'Y',
            'gamePositionZ' => 'Z', 'attachmentFiles' => __('Screenshots'),
            'attachmentFiles.*' => __('Screenshot'),
        ]);

        $validator->after(function ($validator) use ($data): void {
            if ($data->publicUser === null && $this->normalizedContactEmail($data->contactEmail) === null) {
                $validator->errors()->add('contactEmail', __('Guest support tickets must include a contact email.'));
            }

            if ($data->publicUser === null && $data->attachmentFiles !== []) {
                $validator->errors()->add('attachmentFiles', __('Please sign in before uploading screenshots.'));
            }

            if ($data->publicUser !== null
                && ! $this->supportConfig->attachmentsEnabled()
                && $data->attachmentFiles !== []) {
                $validator->errors()->add('attachmentFiles', __('Support attachments are currently disabled.'));
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CreateSupportTicketData $data): array
    {
        return [
            'category' => $data->category,
            'subject' => $data->subject,
            'messageBody' => $data->messageBody,
            'contactEmail' => $data->contactEmail,
            'gamePositionX' => $data->gamePositionX,
            'gamePositionY' => $data->gamePositionY,
            'gamePositionZ' => $data->gamePositionZ,
            'attachmentFiles' => $data->attachmentFiles,
        ];
    }

    /**
     * @return list<string>
     */
    private function publicCategoryValues(): array
    {
        return [
            SupportTicketCategoryKey::General->value,
            SupportTicketCategoryKey::AccountAccess->value,
            SupportTicketCategoryKey::EmailVerification->value,
        ];
    }

    /** Localize form validation without changing shared application-wide validation catalogs.
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'required' => __('The :attribute field is required.'),
            'string' => __('The :attribute must be a string.'),
            'email' => __('The :attribute must be a valid email address.'),
            'in' => __('The selected :attribute is invalid.'),
            'integer' => __('The :attribute must be an integer.'),
            'array' => __('The :attribute must be an array.'),
            'min.string' => __('The :attribute must be at least :min characters.'),
            'max.string' => __('The :attribute may not be greater than :max characters.'),
            'min.numeric' => __('The :attribute must be at least :min.'),
            'max.numeric' => __('The :attribute may not be greater than :max.'),
            'max.array' => __('The :attribute may not have more than :max items.'),
            'max.file' => __('The :attribute may not be greater than :max kilobytes.'),
            'image' => __('The :attribute must be an image.'),
            'mimes' => __('The :attribute must be a file of type: :values.'),
            'mimetypes' => __('The :attribute must be a file of type: :values.'),
        ];
    }

    private function normalizedContactEmail(?string $contactEmail): ?string
    {
        if ($contactEmail === null) {
            return null;
        }

        $normalized = strtolower(trim($contactEmail));

        return $normalized === '' ? null : $normalized;
    }
}
