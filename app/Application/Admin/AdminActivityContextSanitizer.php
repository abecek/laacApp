<?php

declare(strict_types=1);

namespace App\Application\Admin;

class AdminActivityContextSanitizer
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_KEYS = [
        'changed_fields',
        'download_previous_values',
        'download_new_values',
        'download_release_id',
        'download_resource_key',
        'download_release_count',
        'from_category',
        'from_priority',
        'from_status',
        'permission_ids',
        'permission_keys',
        'reason',
        'recovery_key_change_request_id',
        'role_ids',
        'role_key',
        'role_keys',
        'support_ticket_id',
        'source',
        'assigned_admin_user_id',
        'target_admin_user_id',
        'target_public_user_id',
        'to_category',
        'to_priority',
        'to_status',
        'category',
        'base_locale',
        'content_type',
        'locales',
        'seo_page_key',
        'seo_page_path',
        'agreement_key',
        'agreement_version',
        'menu_key',
        'previous_placement',
        'placement',
        'section_id',
        'parent_id',
        'link_ids',
        'link_type',
        'audience',
        'announcement_tone',
        'media_mime_type',
        'media_width',
        'media_height',
        'media_size_bytes',
        'usage_count',
        'album_count',
        'affected_asset_count',
        'result',
        'transport',
        'failure_category',
        'duration_ms',
        'game_account_reconstruction_id',
        'external_account_id',
        'reconstruction_status',
        'conflict_reason',
        'link_send_count',
    ];

    /**
     * @var list<string>
     */
    private const array FORBIDDEN_KEY_PARTS = [
        'email',
        'password',
        'remember_token',
        'secret',
        'token',
        'two_factor',
    ];

    /**
     * Keep audit context intentionally small and free from credentials, tokens, or full model payloads.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function sanitize(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            if (! $this->isAllowedKey((string) $key)) {
                continue;
            }

            if (! $this->isSafeValue($value)) {
                continue;
            }

            $sanitized[(string) $key] = $value;
        }

        return $sanitized;
    }

    /**
     * Require explicit keys and reject sensitive names even if a future allowlist entry is too broad.
     */
    private function isAllowedKey(string $key): bool
    {
        $normalizedKey = strtolower($key);

        foreach (self::FORBIDDEN_KEY_PARTS as $forbiddenPart) {
            if (str_contains($normalizedKey, $forbiddenPart)) {
                return false;
            }
        }

        return in_array($key, self::ALLOWED_KEYS, true);
    }

    /**
     * Allow scalar values and flat scalar lists only; full arrays or models belong outside audit context.
     */
    private function isSafeValue(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_scalar($item) && $item !== null) {
                return false;
            }
        }

        return true;
    }
}
