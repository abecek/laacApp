<?php

declare(strict_types=1);

namespace App\Application\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final readonly class SupportConfiguration
{
    private const int MIN_RATE_LIMIT_ATTEMPTS = 1;

    private const int MAX_RATE_LIMIT_ATTEMPTS = 20;

    private const int MIN_RATE_LIMIT_DECAY_SECONDS = 60;

    private const int MAX_RATE_LIMIT_DECAY_SECONDS = 86_400;

    private const int MIN_ATTACHMENT_FILES = 1;

    private const int MAX_ATTACHMENT_FILES = 10;

    private const int MIN_ATTACHMENT_SIZE_KB = 128;

    private const int MAX_ATTACHMENT_SIZE_KB = 20_480;

    private const int MIN_CONSECUTIVE_PUBLIC_REPLIES = 0;

    private const int MAX_CONSECUTIVE_PUBLIC_REPLIES = 20;

    private const int MIN_GUEST_THREAD_TOKEN_TTL_MINUTES = 5;

    private const int MAX_GUEST_THREAD_TOKEN_TTL_MINUTES = 43_200;

    private const int MIN_MESSAGE_EDIT_WINDOW_SECONDS = 0;

    private const int MAX_MESSAGE_EDIT_WINDOW_SECONDS = 86_400;

    public function __construct(
        private ConfigRepository $config,
    ) {}

    /**
     * Decide whether the public support form can accept new ticket submissions.
     */
    public function ticketsEnabled(): bool
    {
        return (bool) $this->config->get('support.tickets.enabled', true);
    }

    /**
     * Return the normalized maximum number of ticket creations allowed per identity window.
     */
    public function ticketRateLimitMaxAttempts(): int
    {
        return $this->normalizedInteger(
            'support.tickets.rate_limit_max_attempts',
            1,
            self::MIN_RATE_LIMIT_ATTEMPTS,
            self::MAX_RATE_LIMIT_ATTEMPTS,
        );
    }

    /**
     * Return how long ticket creation attempts remain counted.
     */
    public function ticketRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'support.tickets.rate_limit_decay_seconds',
            900,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Decide whether authenticated users can upload support attachments.
     */
    public function attachmentsEnabled(): bool
    {
        return (bool) $this->config->get('support.attachments.enabled', true);
    }

    /**
     * Resolve the storage disk used for support attachment files.
     */
    public function attachmentDisk(): string
    {
        $disk = $this->config->get('support.attachments.disk', 'local');

        return is_string($disk) && $disk !== '' ? $disk : 'local';
    }

    /**
     * Resolve the base support attachment directory on the configured disk.
     */
    public function attachmentDirectory(): string
    {
        $directory = $this->config->get('support.attachments.directory', 'support/attachments');

        return is_string($directory) && $directory !== '' ? trim($directory, '/') : 'support/attachments';
    }

    /**
     * Return the normalized number of files an authenticated user may attach to one ticket.
     */
    public function attachmentMaxFiles(): int
    {
        return $this->normalizedInteger(
            'support.attachments.max_files',
            3,
            self::MIN_ATTACHMENT_FILES,
            self::MAX_ATTACHMENT_FILES,
        );
    }

    /**
     * Return the normalized per-file upload limit in kilobytes.
     */
    public function attachmentMaxFileSizeKilobytes(): int
    {
        return $this->normalizedInteger(
            'support.attachments.max_file_size_kb',
            4096,
            self::MIN_ATTACHMENT_SIZE_KB,
            self::MAX_ATTACHMENT_SIZE_KB,
        );
    }

    /**
     * Decide whether the future CAPTCHA boundary should actively validate a submitted token.
     */
    public function captchaEnabled(): bool
    {
        return (bool) $this->config->get('support.captcha.enabled', false);
    }

    /**
     * Decide whether authenticated public users should see the replying admin nickname in support threads.
     */
    public function publicThreadShowsAdminNickname(): bool
    {
        return (bool) $this->config->get('support.public_thread.show_admin_nickname', true);
    }

    /**
     * Limit how many public-user replies may be sent in a row before an admin must answer.
     */
    public function publicThreadMaxConsecutivePublicReplies(): int
    {
        return $this->normalizedInteger(
            'support.public_thread.max_consecutive_public_replies',
            3,
            self::MIN_CONSECUTIVE_PUBLIC_REPLIES,
            self::MAX_CONSECUTIVE_PUBLIC_REPLIES,
        );
    }

    /**
     * Return how long a guest email thread-access link stays usable.
     */
    public function guestThreadAccessTokenTtlMinutes(): int
    {
        return $this->normalizedInteger(
            'support.public_thread.guest_access_token_ttl_minutes',
            4320,
            self::MIN_GUEST_THREAD_TOKEN_TTL_MINUTES,
            self::MAX_GUEST_THREAD_TOKEN_TTL_MINUTES,
        );
    }

    /**
     * Return how long authenticated public users may edit their last support message.
     */
    public function publicMessageEditWindowSeconds(): int
    {
        return $this->normalizedInteger(
            'support.public_thread.public_message_edit_window_seconds',
            0,
            self::MIN_MESSAGE_EDIT_WINDOW_SECONDS,
            self::MAX_MESSAGE_EDIT_WINDOW_SECONDS,
        );
    }

    /**
     * Return how long admins may edit their own last support reply.
     */
    public function adminMessageEditWindowSeconds(): int
    {
        return $this->normalizedInteger(
            'support.public_thread.admin_message_edit_window_seconds',
            0,
            self::MIN_MESSAGE_EDIT_WINDOW_SECONDS,
            self::MAX_MESSAGE_EDIT_WINDOW_SECONDS,
        );
    }

    /**
     * Normalize support config so invalid environment values cannot leak into runtime behavior.
     */
    private function normalizedInteger(string $configKey, int $defaultValue, int $minimumValue, int $maximumValue): int
    {
        $configuredValue = $this->config->get($configKey);

        if (! is_numeric($configuredValue)) {
            return $defaultValue;
        }

        $normalizedValue = (int) $configuredValue;

        return min(max($normalizedValue, $minimumValue), $maximumValue);
    }
}
