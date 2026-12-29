<?php

/**
 * @package ThemePlate
 * @since   1.11.2
 */

namespace PBWebDev\CardanoPress\ISPO;

class InputHelper
{
    public static function sanitizePostString(string $key): ?string
    {
        $value = $_POST[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        return sanitize_text_field(wp_unslash($value));
    }

    /**
     * A list for the page: the name of a property on it, or the items themselves as JSON.
     * Any other value gives an empty string.
     *
     * @param mixed $value a name, a JSON array, a JSON object or a PHP array
     */
    public static function listNameOrItems($value): string
    {
        if (is_string($value)) {
            if (1 === preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $value)) {
                return $value;
            }

            $value = json_decode($value);
        } elseif (! is_array($value)) {
            return '';
        }

        if (! is_array($value) && ! is_object($value)) {
            return '';
        }

        $json = (string) wp_json_encode($value, JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Keeps a text such as "&quot;" as typed; other ampersands stay, so that older theme copies show them.
        return (string) preg_replace('/&(?=[a-zA-Z0-9_#])/', '\\\\u0026', $json);
    }
}
