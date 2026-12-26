<?php

namespace App\Support\Inbox;

use Illuminate\Http\Request;

class InboxHandoff
{
    /**
     * Keep only a short numeric Dexie shared_inbox id.
     */
    public static function sanitizeId(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $id = trim((string) $value);

        if ($id === '' || strlen($id) > 32 || ! ctype_digit($id)) {
            return null;
        }

        return $id;
    }

    public static function fromRequest(Request $request): ?string
    {
        return self::sanitizeId($request->input('inbox_id'));
    }

    /**
     * Remove Inbox draft query params from an internal return URL so a saved
     * draft does not re-apply after the redirect.
     */
    public static function stripFromUrl(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        unset($query['inbox_id'], $query['inbox_client_uuid']);

        $rebuilt = ($parts['scheme'] ?? 'https') . '://' . $parts['host'];
        if (! empty($parts['port'])) {
            $rebuilt .= ':' . $parts['port'];
        }
        $rebuilt .= $parts['path'] ?? '';
        if ($query !== []) {
            $rebuilt .= '?' . http_build_query($query);
        }
        if (! empty($parts['fragment'])) {
            $rebuilt .= '#' . $parts['fragment'];
        }

        return $rebuilt;
    }

    /**
     * Flash a safe marker after a successful save. The next admin page reads it
     * and marks the local Dexie Inbox item as reviewed.
     */
    public static function flashReviewed(?string $inboxId, string $linkedType, mixed $linkedId = null): void
    {
        if (! $inboxId) {
            return;
        }

        session()->flash('inbox_reviewed', [
            'inbox_id' => $inboxId,
            'linked_type' => $linkedType,
            'linked_id' => $linkedId === null ? null : (string) $linkedId,
        ]);
    }
}
