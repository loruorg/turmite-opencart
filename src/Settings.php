<?php

namespace Turmite\OpenCart;

/**
 * The settings form: its values, its checks and the rule for when the payment method shows.
 */
final class Settings
{
    public const CODE = 'payment_turmite';

    /** Status settings with the ID that a new OpenCart shop has for them. 0 means: the status that the shop gives to new orders. */
    public const STATUSES = ['paid' => 2, 'waiting' => 0, 'hold' => 0, 'expired' => 7, 'refunded' => 11];

    private const SECRETS = ['api_key', 'ipn_secret'];

    /**
     * Values for the form. Secrets are never in them.
     *
     * @param object $config
     * @param int[] $languageIds
     * @param array{title: string, description: string} $defaults
     *
     * @return array<string, mixed>
     */
    public static function forForm($config, array $languageIds, array $defaults): array
    {
        $get = static function (string $name) use ($config) {
            return $config->get(self::CODE . '_' . $name);
        };
        $values = [
            'url' => (string) $get('url'),
            'has_api_key' => (bool) $get('api_key'),
            'has_ipn_secret' => (bool) $get('ipn_secret'),
            'geo_zone_id' => (int) $get('geo_zone_id'),
            'status' => (bool) $get('status'),
            'sort_order' => (int) $get('sort_order'),
        ];
        foreach (self::STATUSES as $name => $default) {
            $values[$name . '_status_id'] = (int) ($get($name . '_status_id') ?: $default ?: $config->get('config_order_status_id'));
        }
        foreach ($languageIds as $id) {
            $values['title'][$id] = (string) ($get('title_' . $id) ?: $defaults['title']);
            $values['description'][$id] = (string) ($get('description_' . $id) ?: $defaults['description']);
        }

        return $values;
    }

    /**
     * Checks the posted form. OpenCart already made the posted text safe for HTML, and templates print it as it is.
     *
     * @param array<string, mixed> $post
     * @param object $config
     * @param int[] $languageIds
     *
     * @return array{values: array<string, string|int>, errors: array<string, string>} errors: language key by field name
     */
    public static function fromPost(array $post, $config, array $languageIds): array
    {
        $text = static function (string $name) use ($post): string {
            $value = $post[self::CODE . '_' . $name] ?? '';

            return is_string($value) ? trim($value) : '';
        };
        $errors = [];
        $url = rtrim(html_entity_decode($text('url'), ENT_QUOTES, 'UTF-8'), '/');
        if ($url !== '' && !self::isServerUrl($url)) {
            $errors['url'] = 'error_url';
        }
        $values = [
            'url' => $url,
            'geo_zone_id' => (int) $text('geo_zone_id'),
            'status' => (int) $text('status'),
            'sort_order' => (int) $text('sort_order'),
        ];
        foreach (self::SECRETS as $name) {
            // The form never shows a saved secret, so an empty field means "no change".
            $values[$name] = html_entity_decode($text($name), ENT_QUOTES, 'UTF-8') ?: (string) $config->get(self::CODE . '_' . $name);
        }
        foreach (array_keys(self::STATUSES) as $name) {
            $values[$name . '_status_id'] = (int) $text($name . '_status_id');
        }
        if (!in_array($values['paid_status_id'], self::paidStatusIds($config), true)
            || in_array($values['paid_status_id'], [$values['waiting_status_id'], $values['hold_status_id']], true)
        ) {
            $errors['paid_status'] = 'error_paid_status';
        }
        foreach ($languageIds as $id) {
            $values['title_' . $id] = $text('title_' . $id);
            $values['description_' . $id] = $text('description_' . $id);
        }
        if ($values['status']) {
            foreach (['url', 'api_key', 'ipn_secret'] as $name) {
                if ($values[$name] === '') {
                    $errors[$name] = 'error_required';
                }
            }
        }

        $prefixed = [];
        foreach ($values as $name => $value) {
            $prefixed[self::CODE . '_' . $name] = $value;
        }

        return ['values' => $prefixed, 'errors' => $errors];
    }

    /**
     * The processing and complete statuses of the shop. A new shop has "Pending" in this list too.
     *
     * @param object $config
     *
     * @return int[]
     */
    public static function paidStatusIds($config): array
    {
        return array_map('intval', array_merge(
            array_values((array) $config->get('config_processing_status')),
            array_values((array) $config->get('config_complete_status'))
        ));
    }

    /**
     * @param object $registry registry of OpenCart
     * @param array<string, mixed> $address payment address, or empty when the shop does not ask for one
     */
    public static function isAvailable($registry, array $address): bool
    {
        $config = $registry->get('config');
        foreach (['status', 'url', 'api_key', 'ipn_secret'] as $name) {
            if (!$config->get(self::CODE . '_' . $name)) {
                return false;
            }
        }
        $geoZoneId = (int) $config->get(self::CODE . '_geo_zone_id');
        if ($geoZoneId === 0 || !isset($address['country_id'])) {
            return true;
        }

        return $registry->get('db')->query(
            'SELECT `zone_to_geo_zone_id` FROM `' . DB_PREFIX . 'zone_to_geo_zone`
            WHERE `geo_zone_id` = ' . $geoZoneId . ' AND `country_id` = ' . (int) $address['country_id'] . '
            AND `zone_id` IN (0, ' . (int) ($address['zone_id'] ?? 0) . ') LIMIT 1'
        )->num_rows > 0;
    }

    /**
     * A text of the current language, or the default text when the field is empty.
     *
     * @param object $config
     */
    public static function text($config, string $name, string $default): string
    {
        return (string) ($config->get(self::CODE . '_' . $name . '_' . (int) $config->get('config_language_id')) ?: $default);
    }

    private static function isServerUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && !array_intersect_key($parts, ['user' => 1, 'query' => 1, 'fragment' => 1]);
    }
}
