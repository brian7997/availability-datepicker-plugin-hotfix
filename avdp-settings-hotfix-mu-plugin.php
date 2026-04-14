<?php
/**
 * Plugin Name: AVDP Settings Save Hotfix (MU)
 * Description: Prevents stale custom availability dates from reappearing by rebuilding date overrides from submitted form data.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('pre_update_option_avdp_settings', 'avdp_hotfix_pre_update_option_settings', 10, 3);

/**
 * Rebuild custom availability overrides directly from POST during AVDP save.
 *
 * This keeps deletions persistent even if the upstream plugin recursively merges
 * list arrays and would otherwise keep stale numeric entries.
 *
 * @param mixed  $new_value Incoming option value.
 * @param mixed  $old_value Existing option value.
 * @param string $option    Option name.
 * @return mixed
 */
function avdp_hotfix_pre_update_option_settings($new_value, $old_value, $option)
{
    if ($option !== 'avdp_settings' || !is_array($new_value)) {
        return $new_value;
    }

    if (!is_admin()) {
        return $new_value;
    }

    if (!isset($_POST['avdp_save_availability'])) {
        return $new_value;
    }

    $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
    if ($page !== 'avdp-availability') {
        return $new_value;
    }

    if (!isset($_POST['date_overrides']) || !is_array($_POST['date_overrides'])) {
        return $new_value;
    }

    $do_raw = wp_unslash($_POST['date_overrides']);

    $blocked_dates = array();
    if (isset($do_raw['blocked_dates']) && is_array($do_raw['blocked_dates'])) {
        foreach ($do_raw['blocked_dates'] as $date) {
            $d = sanitize_text_field($date);
            if ($d !== '') {
                $blocked_dates[] = $d;
            }
        }
    }
    $blocked_dates = array_values(array_unique($blocked_dates));

    $allowed_dates = array();
    if (isset($do_raw['allowed_dates']) && is_array($do_raw['allowed_dates'])) {
        foreach ($do_raw['allowed_dates'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $d = isset($item['date']) ? sanitize_text_field($item['date']) : '';
            if ($d === '') {
                continue;
            }

            $start = isset($item['start']) ? sanitize_text_field($item['start']) : '09:00';
            $end = isset($item['end']) ? sanitize_text_field($item['end']) : '17:00';

            if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $start)) {
                $start = '09:00';
            }
            if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $end)) {
                $end = '17:00';
            }

            $allowed_dates[] = array(
                'date' => $d,
                'start' => $start,
                'end' => $end,
            );
        }
    }

    $unique_allowed = array();
    $seen = array();
    foreach ($allowed_dates as $allowed_item) {
        $key = $allowed_item['date'] . '|' . $allowed_item['start'] . '|' . $allowed_item['end'];
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $unique_allowed[] = $allowed_item;
    }

    if (!isset($new_value['availability_rules']) || !is_array($new_value['availability_rules'])) {
        $new_value['availability_rules'] = array();
    }

    $new_value['availability_rules']['date_overrides'] = array(
        'blocked_dates' => $blocked_dates,
        'allowed_dates' => array_values($unique_allowed),
    );

    return $new_value;
}
