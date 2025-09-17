<?php
/**
 * Plugin Name:       Linked Media Without Import
 * Description:       Linked Media Without Import is a WordPress plugin that allows you to link media without importing them.
 * Requires at least: 5.8
 * Requires PHP:      7.0
 * Version:           1.0.0
 * Author:            Tensor Ray
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       linked-media-without-import
 */
namespace rayhome1987\lmwi;

defined('ABSPATH') or die('No direct script access allowed!');

if (!class_exists('LinkedMediaWithoutImport')) {
    class LinkedMediaWithoutImport
    {
        public function __construct()
        {
            add_action('init', [$this, 'init']);
            add_filter('get_attached_file', [$this, 'get_attached_file'], 10, 2);
            add_filter('wp_prepare_attachment_for_js', [$this, 'prepare_attachment_for_js'], 10, 3);
            add_filter('wp_get_attachment_image_src', [$this, 'get_attachment_image_src'], 10, 4);
            add_filter('attachment_link', [$this, 'attachment_link'], 10, 2);
        }

        public function init()
        {
            add_action('rest_api_init', [$this, 'register_rest_routes']);
            add_action('enqueue_block_editor_assets', [$this, 'enqueue_editor_assets']);
            add_action('admin_menu', [$this, 'add_admin_menu']);
            add_action('post-plupload-upload-ui', [$this, 'add_upload_ui']);
            add_action('post-html-upload-ui', [$this, 'add_upload_ui']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        }

        public function add_admin_menu()
        {
            add_media_page(
                __('Add External Media', 'linked-media-without-import'),
                __('Add External Media', 'linked-media-without-import'),
                'upload_files',
                'lmwi-add-external-media',
                [$this, 'render_admin_page']
            );
        }

        public function render_admin_page()
        {
            echo '<div id="lmwi-admin-app"></div>';
        }

        public function add_upload_ui()
        {
            echo '<div style="margin-top: 20px;"><a href="' . esc_url(admin_url('upload.php?page=lmwi-add-external-media')) . '" class="button button-primary">' . esc_html(__('Add External Media', 'linked-media-without-import')) . '</a></div>';
        }

        public function enqueue_admin_assets($hook)
        {
            // Target our admin page and the media upload page.
            if ('media_page_lmwi-add-external-media' !== $hook && 'media-new.php' !== $hook) {
                return;
            }

            $asset_file_path = plugin_dir_path(__FILE__) . 'build/admin.asset.php';
            if (!file_exists($asset_file_path)) {
                // In case the admin build file doesn't exist, we shouldn't proceed.
                return;
            }
            $asset_file = include($asset_file_path);

            wp_enqueue_style('wp-components');

            wp_enqueue_script(
                'lmwi-admin-script',
                plugin_dir_url(__FILE__) . 'build/admin.js',
                $asset_file['dependencies'],
                $asset_file['version'],
                true
            );
            wp_set_script_translations('lmwi-admin-script', 'linked-media-without-import', plugin_dir_path(__FILE__) . 'languages');
            $admin_css_path = plugin_dir_path(__FILE__) . 'build/admin.css';
            if (file_exists($admin_css_path)) {
                wp_enqueue_style(
                    'lmwi-admin-style',
                    plugin_dir_url(__FILE__) . 'build/admin.css',
                    [],
                    $asset_file['version']
                );
            }
        }

        public function enqueue_editor_assets() {
            $asset_file = include(plugin_dir_path(__FILE__) . 'build/index.asset.php');

            wp_enqueue_script(
                'lmwi-editor-script',
                plugin_dir_url(__FILE__) . 'build/index.js',
                $asset_file['dependencies'],
                $asset_file['version']
            );

            wp_set_script_translations('lmwi-editor-script', 'linked-media-without-import', plugin_dir_path(__FILE__) . 'languages');
        }

        public function get_attached_file($file, $attachment_id)
        {
            if (empty($file)) {
                $post = get_post($attachment_id);
                if (get_post_type($post) == 'attachment' && get_post_meta($attachment_id, '_lmwi_is_external', true)) {
                    return $post->guid;
                }
            }
            return $file;
        }

        public function prepare_attachment_for_js($response, $attachment, $meta)
        {
            if (get_post_meta($attachment->ID, '_lmwi_is_external', true)) {
                $response['url'] = $attachment->guid;
                $response['link'] = $attachment->guid;
                if (isset($meta['width'], $meta['height'])) {
                    $response['sizes'] = [
                        'full' => [
                            'url' => $attachment->guid,
                            'width' => $meta['width'],
                            'height' => $meta['height'],
                            'orientation' => ($meta['width'] > $meta['height']) ? 'landscape' : 'portrait',
                        ]
                    ];
                } else {
                    $response['sizes'] = [
                        'full' => [
                            'url' => $attachment->guid,
                        ]
                    ];
                }
            }
            return $response;
        }

        public function get_attachment_image_src($image, $attachment_id, $size, $icon)
        {
            if (get_post_meta($attachment_id, '_lmwi_is_external', true)) {
                $meta = wp_get_attachment_metadata($attachment_id);
                $width = isset($meta['width']) ? $meta['width'] : 0;
                $height = isset($meta['height']) ? $meta['height'] : 0;
                $url = get_post($attachment_id)->guid;
                return [$url, $width, $height];
            }
            return $image;
        }

        public function attachment_link($link, $post_id)
        {
            if (get_post_meta($post_id, '_lmwi_is_external', true)) {
                $post = get_post($post_id);
                return $post->guid;
            }
            return $link;
        }

        public function register_rest_routes()
        {
            register_rest_route('lmwi/v1', '/add-media', [
                'methods' => 'POST',
                'callback' => [$this, 'handle_add_media_request'],
                'permission_callback' => [$this, 'check_permissions'],
                'args' => [
                    'urls' => [
                        'required' => true,
                        'validate_callback' => function ($param) {
                            return is_array($param);
                        },
                        'sanitize_callback' => function ($param) {
                            if (!is_array($param)) {
                                return [];
                            }
                            return array_map('esc_url_raw', $param);
                        },
                    ],
                ],
            ]);
        }

        public function check_permissions()
        {
            return current_user_can('upload_files');
        }

        public function handle_add_media_request($request)
        {
            $urls = $request->get_param('urls');
            $attachment_ids = [];
            $errors = [];

            foreach ($urls as $url) {
                $result = $this->create_attachment_from_url($url);
                if (is_wp_error($result)) {
                    $errors[] = [
                        'url' => $url,
                        'message' => $result->get_error_message(),
                    ];
                } else {
                    $attachment_ids[] = $result;
                }
            }

            if (!empty($errors)) {
                return new \WP_REST_Response(['success' => false, 'errors' => $errors], 400);
            }

            $attachments = [];
            foreach ($attachment_ids as $attachment_id) {
                if ($attachment = wp_prepare_attachment_for_js($attachment_id)) {
                    $attachments[] = $attachment;
                }
            }

            return new \WP_REST_Response(['success' => true, 'attachments' => $attachments], 200);
        }

        private function get_attachment_id_by_url($url)
        {
            global $wpdb;
            $attachment_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE guid=%s AND post_type='attachment'", $url));
            return $attachment_id;
        }

        private function create_attachment_from_url($url)
        {
            $url = esc_url_raw(trim($url));
            if (empty($url)) {
                return new \WP_Error('invalid_url', __('Invalid URL provided.', 'linked-media-without-import'));
            }

            if ($existing_id = $this->get_attachment_id_by_url($url)) {
                return $existing_id;
            }

            $url_parts = wp_parse_url($url);
            $referer = '';
            if (isset($url_parts['scheme']) && isset($url_parts['host'])) {
                $referer = $url_parts['scheme'] . '://' . $url_parts['host'];
            }

            $response = wp_remote_head($url, [
                'timeout' => 10,
                'headers' => [
                    'Referer' => $referer,
                ],
            ]);

            $response_code = wp_remote_retrieve_response_code($response);
            $content_type = wp_remote_retrieve_header($response, 'content-type');

            if ($response_code === 404) {
                return new \WP_Error('image_not_found', __('The image was not found (404). Please check the URL.', 'linked-media-without-import'));
            }

            if ($response_code === 403) {
                return new \WP_Error('hotlink_protected', __('Access to the image is forbidden (403). It is likely hotlink protected.', 'linked-media-without-import'));
            }

            if ($response_code !== 200 || strpos($content_type, 'image/') !== 0) {
                 return new \WP_Error('not_an_image', __('The URL does not point to a valid image or the server is preventing access.', 'linked-media-without-import'));
            }

            $image_size = @getimagesize($url);
            if (!empty($image_size)) {
                // Use accurate data from getimagesize if available.
                $mime_type = $image_size['mime'];
                $width = $image_size[0];
                $height = $image_size[1];
            } else {
                // Fallback to data from the HEAD request.
                $mime_type = $content_type;
                $width = 0;
                $height = 0;
            }

            $filename = wp_basename($url);
            $attachment_data = [
                'guid' => $url,
                'post_mime_type' => $mime_type,
                'post_title' => preg_replace('/\.[^.]+$/', '', $filename),
                'post_status' => 'inherit',
                'comment_status' => get_option('default_comment_status'),
                'ping_status'    => get_option('default_ping_status'),
            ];

            $attachment_id = wp_insert_attachment($attachment_data, $filename);

            if (is_wp_error($attachment_id)) {
                return $attachment_id;
            }

            $attachment_metadata = [
                'width' => $width,
                'height' => $height,
                'file' => $url, 
            ];

            wp_update_attachment_metadata($attachment_id, $attachment_metadata);
            update_post_meta($attachment_id, '_lmwi_is_external', true);

            return $attachment_id;
        }
    }

    new LinkedMediaWithoutImport();
}