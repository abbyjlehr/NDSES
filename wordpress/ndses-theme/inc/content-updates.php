<?php
/**
 * One-time content updates that ship with a theme release. Each runs once
 * (tracked in the ndses_content_updates option) and only changes content
 * that still holds the old value, so anything an editor has already
 * changed in wp-admin is left alone. After running, the content is ordinary
 * wp-admin content again.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', function () {
    if (!function_exists('get_field') || wp_installing()) {
        return;
    }
    $done = (array) get_option('ndses_content_updates', []);
    $updates = [
        'feedback-2026-11-28' => 'ndses_content_update_feedback_1128',
    ];
    $changed = false;
    foreach ($updates as $key => $callback) {
        if (!empty($done[$key])) {
            continue;
        }
        $done[$key] = $callback() ?: gmdate('c');
        $changed = true;
    }
    if ($changed) {
        update_option('ndses_content_updates', $done, false);
    }
}, 20);

/**
 * NDS website feedback, 28 Nov 2026:
 * - Home banner heading "Reliable, locally owned …".
 * - Commercial banner picture: a rear-load dumpster. Added to the Media
 *   Library and set in the Commercial page's Hero box, replacing the old
 *   front-load illustration.
 */
function ndses_content_update_feedback_1128(): string
{
    $log = [];

    $home_id = (int) get_option('page_on_front');
    if ($home_id && trim((string) get_post_meta($home_id, 'hero_heading', true)) === 'Reliable local trash, recycling, and dumpster service') {
        update_post_meta($home_id, 'hero_heading', 'Reliable, locally owned trash, recycling, and dumpster service');
        $log[] = 'home heading';
    }

    $commercial = get_page_by_path('commercial');
    if ($commercial) {
        $current = (int) get_post_meta($commercial->ID, 'hero_image', true);
        $current_file = $current ? basename((string) get_attached_file($current)) : '';
        // Only replace the original front-load illustration (or an empty box).
        if (!$current || str_starts_with($current_file, 'hero-commercial-dumpster')) {
            $attachment_id = ndses_import_theme_image('commercial-rear-load-dumpster.jpg', 'Rear-load commercial dumpster');
            if ($attachment_id) {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', 'Green rear-load commercial dumpster beside a brick building');
                update_post_meta($commercial->ID, 'hero_image', $attachment_id);
                update_post_meta($commercial->ID, 'hero_image_alt', 'Green rear-load commercial dumpster beside a brick building');
                $log[] = 'commercial image ' . $attachment_id;
            }
        }
    }

    return gmdate('c') . ($log ? ': ' . implode(', ', $log) : ': nothing to change');
}

/** Copies an image from the theme into the Media Library once; returns its attachment ID. */
function ndses_import_theme_image(string $file, string $title): int
{
    $existing = get_posts(['post_type' => 'attachment', 'name' => sanitize_title(pathinfo($file, PATHINFO_FILENAME)), 'numberposts' => 1, 'fields' => 'ids', 'post_status' => 'inherit']);
    if ($existing) {
        return (int) $existing[0];
    }
    $source = get_theme_file_path('/assets/images/' . $file);
    if (!is_readable($source)) {
        return 0;
    }
    $upload = wp_upload_bits($file, null, (string) file_get_contents($source));
    if (!empty($upload['error'])) {
        return 0;
    }
    $type = wp_check_filetype($upload['file']);
    $id = wp_insert_attachment([
        'post_mime_type' => $type['type'] ?: 'image/jpeg',
        'post_title' => $title,
        'post_name' => sanitize_title(pathinfo($file, PATHINFO_FILENAME)),
        'post_status' => 'inherit',
    ], $upload['file']);
    if (!$id || is_wp_error($id)) {
        return 0;
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));

    return (int) $id;
}
