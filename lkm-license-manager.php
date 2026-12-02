<?php
/**
 * Plugin Name: ATV License Manager For WooCommerce
 * Description: Manages license/activation codes for WooCommerce orders across multiple software applications.
 * Version: 1.5.3
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: atv-license-manager-for-woocommerce
 * Author: Arun Thomas
 * Author URI: https://www.atvsoftwarelabs.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ATV_LICENSE_MANAGER_VERSION', '1.5.3');

if (!class_exists('ATV_License_Manager')) {

class ATV_License_Manager {
    private $table_name;
    private $apps_table_name;

    public static function run() {
        static $instance = null;
        if (null === $instance) {
            $instance = new self();
        }
        return $instance;
    }

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'lkm_license_codes';
        $this->apps_table_name = $wpdb->prefix . 'lkm_apps';

        register_activation_hook(__FILE__, array($this, 'install'));

        add_action('admin_init', array($this, 'ensure_table_exists'));

        add_action('admin_menu', array($this, 'add_admin_menu'));

        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        add_action('add_meta_boxes', array($this, 'add_product_app_metabox'));
        add_action('save_post_product', array($this, 'save_product_app_metabox'));
        
        add_action('woocommerce_order_status_completed', array($this, 'assign_license_code'), 1);
        add_action('woocommerce_order_status_processing', array($this, 'assign_license_code'), 1);
        add_action('woocommerce_new_order', array($this, 'assign_license_code'), 1);
        
        add_action('woocommerce_thankyou', array($this, 'show_license_code_thankyou'));
        
        add_action('add_meta_boxes', array($this, 'add_license_meta_box'), 10, 2);
        
        add_action('woocommerce_admin_order_data_after_billing_address', array($this, 'display_license_in_admin'), 10, 1);
        
        add_filter('manage_edit-shop_order_columns', array($this, 'add_order_list_column'));
        add_action('manage_shop_order_posts_custom_column', array($this, 'show_order_list_column'), 10, 2);
        
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_order_list_column'));
        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'show_order_list_column_hpos'), 10, 2);
        
        add_filter('woocommerce_email_order_meta_fields', array($this, 'add_license_to_email'), 10, 3);
        
        add_action('woocommerce_after_account_downloads', array($this, 'show_license_in_downloads'));
        
        add_action('woocommerce_view_order', array($this, 'display_license_in_customer_order'), 20, 1);

        add_filter('woocommerce_locate_template', array($this, 'override_email_templates'), 10, 3);

        add_action('wp_ajax_atv_license_manager_generate_codes', array($this, 'ajax_generate_codes'));

        add_action('rest_api_init', array($this, 'register_rest_api'));
    }

    public function add_license_meta_box($post_type, $post) {
        $screen = 'shop_order';
        
        if (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')) {
            $custom_orders_table_controller = wc_get_container()->get('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController');
            if ($custom_orders_table_controller && $custom_orders_table_controller->custom_orders_table_usage_is_enabled()) {
                $screen = wc_get_page_screen_id('shop-order');
            }
        }
            
        if ($post_type === 'shop_order' || $post_type === $screen) {
            add_meta_box(
                'atv_license_manager_license_key',
                'License Key',
                array($this, 'render_license_meta_box'),
                $screen,
                'side',
                'default'
            );
        }
    }

    public function render_license_meta_box($object) {
        $order = (is_a($object, 'WP_Post')) ? wc_get_order($object->ID) : $object;
        $code = $order->get_meta('_lkm_license_code');
        
        if ($code) {
            echo '<div style="padding:10px;background:#f5f5f5;">';
            echo '<strong>License Key:</strong> ' . esc_html($code);
            echo '</div>';
        } else {
            echo '<p style="color:#666;">No license key assigned.</p>';
        }
    }

    public function display_license_in_admin($order) {
        $code = $order->get_meta('_lkm_license_code');
        if ($code) {
            echo '<p><strong>License Key:</strong> ' . esc_html($code) . '</p>';
        }
    }

    public function add_order_list_column($columns) {
        $columns['atvlm_license'] = 'License Key';
        return $columns;
    }

    public function show_order_list_column($column, $post_id) {
        if ($column === 'atvlm_license') {
            $code = get_post_meta($post_id, '_lkm_license_code', true);
            echo $code ? esc_html($code) : '-';
        }
    }

    public function show_order_list_column_hpos($column, $order) {
        if ($column === 'atvlm_license') {
            $code = $order->get_meta('_lkm_license_code');
            echo $code ? esc_html($code) : '-';
        }
    }

    public function install() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $this->table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            app_id mediumint(9) DEFAULT 1,
            code varchar(255) NOT NULL UNIQUE,
            used tinyint(1) DEFAULT 0,
            order_id bigint(20) DEFAULT 0,
            customer_email varchar(255) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        $apps_sql = "CREATE TABLE $this->apps_table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            slug varchar(100) NOT NULL UNIQUE,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        dbDelta($apps_sql);

        $existing_apps = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->apps_table_name));
        if (!$existing_apps) {
            $wpdb->insert($this->apps_table_name, array('name' => 'ProGrade Finance', 'slug' => 'prograde-finance'));
        }
    }

    public function ensure_table_exists() {
        global $wpdb;
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $this->table_name)) === $this->table_name;
        if (!$table_exists) {
            $found = $wpdb->get_col("SHOW TABLES LIKE '%lkm_license_codes'");
            if (!empty($found) && is_string($found[0]) && 0 === strpos($found[0], $wpdb->prefix)) {
                $wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i', $found[0], $this->table_name));
            } else {
                $this->install();
            }
        }

        $apps_table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $this->apps_table_name)) === $this->apps_table_name;
        if (!$apps_table_exists) {
            $this->install();
        } else {
            $existing_apps = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->apps_table_name));
            if (!$existing_apps) {
                $wpdb->insert($this->apps_table_name, array('name' => 'ProGrade Finance', 'slug' => 'prograde-finance'));
            }
        }

        $columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $this->table_name), 0);

        if (!in_array('app_id', $columns)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN app_id mediumint(9) DEFAULT 1 AFTER id', $this->table_name));
        }

        if (!in_array('activated', $columns)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN activated tinyint(1) DEFAULT 0 AFTER used', $this->table_name));
        }

        if (!in_array('mac_address', $columns)) {
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN mac_address varchar(255) DEFAULT '' AFTER activated", $this->table_name));
        }

        if (!in_array('customer_email', $columns)) {
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN customer_email varchar(255) DEFAULT '' AFTER order_id", $this->table_name));
        }
    }

    public function add_admin_menu() {
        add_menu_page('License Keys', 'License Keys', 'manage_options', 'atv-license-manager', array($this, 'admin_page'), 'dashicons-tickets-alt', 100);
        add_submenu_page('atv-license-manager', 'Apps', 'Apps', 'manage_options', 'atv-license-manager-apps', array($this, 'apps_page'));

        $apps = $this->get_apps();
        foreach ($apps as $app) {
            add_submenu_page(
                'atv-license-manager',
                $app->name,
                $app->name,
                'manage_options',
                'atv-license-manager-app-' . $app->slug,
                array($this, 'admin_page')
            );
        }
    }

    public function enqueue_admin_scripts($hook) {
        if ('toplevel_page_atv-license-manager' !== $hook && false === strpos($hook, 'atv-license-manager_page_atv-license-manager-app-')) {
            return;
        }
        wp_enqueue_script(
            'atv-license-manager-admin',
            plugin_dir_url(__FILE__) . 'js/atv-license-manager-admin.js',
            array(),
            ATV_LICENSE_MANAGER_VERSION,
            true
        );
        wp_add_inline_script(
            'atv-license-manager-admin',
            'window.atvLicenseManagerAdmin = ' . wp_json_encode(array(
                'nonce' => wp_create_nonce('atv_license_manager_generate_codes_nonce'),
                'ajaxUrl' => admin_url('admin-ajax.php'),
            )) . ';',
            'before'
        );
    }

    public function get_apps() {
        global $wpdb;
        $apps_table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $this->apps_table_name)) === $this->apps_table_name;
        if (!$apps_table_exists) {
            $this->ensure_table_exists();
        }
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id ASC', $this->apps_table_name));
    }

    public function get_app_by_slug($slug) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE slug = %s', $this->apps_table_name, $slug));
    }

    public function get_app_by_id($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->apps_table_name, $id));
    }

    public function apps_page() {
        global $wpdb;

        if (isset($_POST['atv_license_manager_add_app']) && check_admin_referer('atv_license_manager_add_app_nonce')) {
            $name = isset($_POST['app_name']) ? sanitize_text_field(wp_unslash($_POST['app_name'])) : '';
            $slug = isset($_POST['app_slug']) ? sanitize_title(wp_unslash($_POST['app_slug'])) : '';

            if (empty($slug)) {
                $slug = sanitize_title($name);
            }

            if (!empty($name) && !empty($slug)) {
                $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $this->apps_table_name, $slug));
                if (!$existing) {
                    $wpdb->insert($this->apps_table_name, array('name' => $name, 'slug' => $slug));
                    echo '<div class="notice notice-success"><p>' . esc_html($name . ' app added successfully.') . '</p></div>';
                } else {
                    echo '<div class="notice notice-error"><p>An app with slug "' . esc_html($slug) . '" already exists.</p></div>';
                }
            } else {
                echo '<div class="notice notice-error"><p>Please provide an app name and slug.</p></div>';
            }
        }

        if (isset($_POST['atv_license_manager_delete_app']) && check_admin_referer('atv_license_manager_delete_app_nonce') && !empty($_POST['app_id'])) {
            $app_id = intval($_POST['app_id']);
            $codes_count = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE app_id = %d', $this->table_name, $app_id));
            if ($codes_count > 0) {
                echo '<div class="notice notice-error"><p>Cannot delete this app. It still has ' . intval($codes_count) . ' license code(s). Move or delete its codes first.</p></div>';
            } else {
                $wpdb->delete($this->apps_table_name, array('id' => $app_id));
                echo '<div class="notice notice-success"><p>App deleted.</p></div>';
            }
        }

        $apps = $this->get_apps();
        $codes_count_by_app = array();
        foreach ($apps as $app) {
            $codes_count_by_app[$app->id] = intval($wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE app_id = %d', $this->table_name, $app->id)));
        }
        ?>
        <div class="wrap">
            <h1>License Key Apps</h1>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <h2>Add New App</h2>
                <form method="post">
                    <?php wp_nonce_field('atv_license_manager_add_app_nonce'); ?>
                    <p><label>App Name<br><input type="text" name="app_name" required style="width:300px;" placeholder="e.g. ATV PDF Editor"></label></p>
                    <p><label>App Slug (URL-friendly, e.g. atv-pdf-editor)<br><input type="text" name="app_slug" style="width:300px;" placeholder="e.g. atv-pdf-editor"></label></p>
                    <p><input type="submit" name="atv_license_manager_add_app" class="button button-primary" value="Add App"></p>
                </form>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;">
                <h2>Apps</h2>
                <table class="widefat">
                    <thead><tr><th>ID</th><th>Name</th><th>Slug</th><th>License Codes</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php if ($apps): foreach ($apps as $app): ?>
                        <tr>
                            <td><?php echo esc_html($app->id); ?></td>
                            <td><a href="<?php echo esc_url(admin_url('admin.php?page=atv-license-manager-app-' . $app->slug)); ?>"><?php echo esc_html($app->name); ?></a></td>
                            <td><code><?php echo esc_html($app->slug); ?></code></td>
                            <td><?php echo esc_html($codes_count_by_app[$app->id]); ?></td>
                            <td>
                                <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=atv-license-manager-app-' . $app->slug)); ?>">Open</a>
                                <?php if ($codes_count_by_app[$app->id] === 0): ?>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field('atv_license_manager_delete_app_nonce'); ?>
                                    <input type="hidden" name="app_id" value="<?php echo esc_attr($app->id); ?>">
                                    <input type="submit" name="atv_license_manager_delete_app" class="button button-link-delete" value="Delete" onclick="return confirm('Delete this app?');">
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="5">No apps configured yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function admin_page() {
        global $wpdb;

        $app = $this->get_current_admin_app();
        if (!$app) {
            echo '<div class="notice notice-error"><p>No app configured. Add an app from the Apps page.</p></div>';
            return;
        }
        $app_id = intval($app->id);

        if (isset($_POST['atv_license_manager_add_codes']) && check_admin_referer('atv_license_manager_add_codes_nonce')) {
            $codes = isset($_POST['codes']) ? explode("\n", sanitize_textarea_field(wp_unslash($_POST['codes']))) : array();
            $added = 0;
            foreach ($codes as $code) {
                $code = trim($code);
                if (!empty($code)) {
                    $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE code = %s', $this->table_name, $code));
                    if (!$existing) {
                        $wpdb->insert($this->table_name, array('code' => $code, 'used' => 0, 'app_id' => $app_id));
                        $added++;
                    }
                }
            }
            echo '<div class="notice notice-success"><p>' . esc_html($added . ' codes added.') . '</p></div>';
        }

        if (isset($_POST['atv_license_manager_reset_used']) && check_admin_referer('atv_license_manager_reset_used_nonce')) {
            $wpdb->query($wpdb->prepare('UPDATE %i SET activated = 0 WHERE used = 1 AND app_id = %d', $this->table_name, $app_id));
            echo '<div class="notice notice-success"><p>All activations have been deactivated. Codes remain assigned.</p></div>';
        }

        if (isset($_POST['atv_license_manager_delete_codes']) && check_admin_referer('atv_license_manager_delete_codes_nonce') && !empty($_POST['delete_codes'])) {
            $codes_to_delete = array_map('intval', $_POST['delete_codes']);
            foreach ($codes_to_delete as $code_id) {
                $wpdb->delete($this->table_name, array('id' => $code_id, 'used' => 0, 'app_id' => $app_id));
            }
            echo '<div class="notice notice-success"><p>Selected codes have been deleted.</p></div>';
        }

        if (isset($_POST['atv_license_manager_delete_all_available']) && check_admin_referer('atv_license_manager_delete_all_available_nonce')) {
            $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE used = 0 AND app_id = %d', $this->table_name, $app_id));
            echo '<div class="notice notice-success"><p>All available codes have been deleted.</p></div>';
        }

        if (isset($_POST['atv_license_manager_assign_key']) && check_admin_referer('atv_license_manager_assign_key_nonce')) {
            $assign_email = isset($_POST['assign_email']) ? sanitize_email(wp_unslash($_POST['assign_email'])) : '';
            $assign_order_id = isset($_POST['assign_order_id']) ? intval($_POST['assign_order_id']) : 0;

            if (empty($assign_email)) {
                echo '<div class="notice notice-error"><p>Please provide a customer email.</p></div>';
            } else {
                $code_row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE used = 0 AND app_id = %d ORDER BY id DESC LIMIT 1', $this->table_name, $app_id));
                if (!$code_row) {
                    echo '<div class="notice notice-error"><p>No available codes for this app. Add codes first.</p></div>';
                } else {
                    $order_meta_ok = false;
                    if ($assign_order_id > 0) {
                        $order = wc_get_order($assign_order_id);
                        if ($order) {
                            $order->update_meta_data('_lkm_license_code', $code_row->code);
                            $order->save();
                            $order_meta_ok = true;
                        } else {
                            echo '<div class="notice notice-warning"><p>Order ' . intval($assign_order_id) . ' not found. Key will be assigned to the email only.</p></div>';
                        }
                    }

                    $wpdb->update(
                        $this->table_name,
                        array('used' => 1, 'order_id' => $order_meta_ok ? $assign_order_id : 0, 'customer_email' => $assign_email),
                        array('id' => $code_row->id)
                    );

                    $sent = wp_mail($assign_email, 'Your License Key', 'Your license key is: ' . $code_row->code);
                    echo '<div class="notice notice-' . ($sent ? 'success' : 'warning') . '"><p>Key ' . esc_html($code_row->code) . ' assigned to ' . esc_html($assign_email) . '. Email ' . ($sent ? 'sent.' : 'failed to send.') . '</p></div>';
                }
            }
        }

        $available_codes = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE used = 0 AND app_id = %d ORDER BY id DESC', $this->table_name, $app_id));
        $assigned_codes = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE used = 1 AND activated = 0 AND app_id = %d ORDER BY id DESC', $this->table_name, $app_id));
        $all_used_codes = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE used = 1 AND app_id = %d ORDER BY id DESC', $this->table_name, $app_id));

        $columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $this->table_name), 0);
        $has_mac = in_array('mac_address', $columns);
        ?>
        <div class="wrap">
            <h1>ATV License Manager For WooCommerce - <?php echo esc_html($app->name); ?></h1>
            <div style="display:flex;gap:20px;margin-bottom:20px;">
                <div style="background:#fff;padding:20px;border:1px solid #ccc;flex:1;">
                    <h2>Add New Codes</h2>
                    <form method="post">
                        <?php wp_nonce_field('atv_license_manager_add_codes_nonce'); ?>
                        <textarea id="atvlm-codes-textarea" name="codes" rows="10" cols="50" placeholder="Enter one code per line"></textarea>
                        <p><input type="submit" name="atv_license_manager_add_codes" class="button button-primary" value="Add Codes"></p>
                    </form>
                </div>
                <div style="background:#fff;padding:20px;border:1px solid #ccc;flex:1;">
                    <h2>Code Generator</h2>
                    <p style="color:#666;font-size:12px;">Generates unique 24-character alphanumeric codes that are guaranteed not to conflict with existing codes.</p>
                    <p>
                        <label for="atvlm-gen-count"><strong>Number of codes to generate:</strong></label><br>
                        <input type="number" id="atvlm-gen-count" min="1" max="500" value="10" style="width:80px;">
                    </p>
                    <p>
                        <button type="button" id="atvlm-generate-btn" class="button button-secondary">Generate Codes</button>
                    </p>
                    <div id="atvlm-generated-box" style="display:none;margin-top:10px;">
                        <h3 style="margin:0 0 5px;">Generated Codes (<span id="atvlm-gen-total">0</span>)</h3>
                        <textarea id="atvlm-generated-codes" rows="8" cols="50" readonly style="background:#f9f9f9;width:100%;box-sizing:border-box;"></textarea>
                        <p style="margin-top:8px;">
                            <button type="button" id="atvlm-insert-btn" class="button button-primary">Insert into Add New Codes</button>
                            <button type="button" id="atvlm-copy-btn" class="button button-secondary">Copy to Clipboard</button>
                        </p>
                    </div>
                    <div id="atvlm-gen-status" style="display:none;margin-top:8px;padding:8px;"></div>
                </div>
                <div style="background:#fff;padding:20px;border:1px solid #ccc;flex:1;">
                    <h2>Statistics</h2>
                    <p><strong>Available:</strong> <?php echo count($available_codes); ?></p>
                    <p><strong>Assigned (not activated):</strong> <?php echo count($assigned_codes); ?></p>
                    <p><strong>All Assigned:</strong> <?php echo count($all_used_codes); ?></p>
                </div>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <form method="post">
                    <?php wp_nonce_field('atv_license_manager_reset_used_nonce'); ?>
                    <p><input type="submit" name="atv_license_manager_reset_used" class="button button-secondary" value="Deactivate All" onclick="return confirm('Deactivate all currently active licenses?');"></p>
                </form>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <h2>Assign a Key</h2>
                <p style="color:#666;font-size:12px;">Picks an available code from this app's pool, assigns it to the customer, and emails the key.</p>
                <form method="post">
                    <?php wp_nonce_field('atv_license_manager_assign_key_nonce'); ?>
                    <p>
                        <label for="atvlm-assign-email"><strong>Customer Email:</strong></label><br>
                        <input type="email" id="atvlm-assign-email" name="assign_email" required style="width:300px;" placeholder="customer@example.com">
                    </p>
                    <p>
                        <label for="atvlm-assign-order"><strong>Order ID (optional):</strong></label><br>
                        <input type="text" id="atvlm-assign-order" name="assign_order_id" style="width:300px;" placeholder="e.g. 1234">
                    </p>
                    <p>
                        <input type="submit" name="atv_license_manager_assign_key" class="button button-primary" value="Assign Key">
                    </p>
                </form>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <h2>Available Codes</h2>
                <form method="post">
                    <?php wp_nonce_field('atv_license_manager_delete_codes_nonce'); ?>
                    <table class="widefat">
                        <thead><tr><th style="width:40px;">Select</th><th>ID</th><th>Code</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if ($available_codes): foreach ($available_codes as $c): ?>
                            <tr><td><input type="checkbox" name="delete_codes[]" value="<?php echo esc_attr($c->id); ?>"></td><td><?php echo esc_html($c->id); ?></td><td><?php echo esc_html($c->code); ?></td><td>Available</td></tr>
                            <?php endforeach; else: ?>
                            <tr><td colspan="4">No available codes.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <p style="margin-top:10px;">
                        <input type="submit" name="atv_license_manager_delete_codes" class="button button-secondary" value="Delete Selected" onclick="return confirm('Delete selected codes?');">
                        <?php wp_nonce_field('atv_license_manager_delete_all_available_nonce'); ?>
                        <input type="submit" name="atv_license_manager_delete_all_available" class="button button-secondary" value="Delete All Available" onclick="return confirm('Delete ALL available codes?');">
                    </p>
                </form>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <h2>Assigned Codes (Sent to customer, not yet activated)</h2>
                <table class="widefat">
                    <thead><tr><th>ID</th><th>Code</th><th>Order ID</th><th>Customer Email</th><th>MAC Address</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php if ($assigned_codes): foreach ($assigned_codes as $c): ?>
                        <tr style="background:#fff3cd;"><td><?php echo esc_html($c->id); ?></td><td><?php echo esc_html($c->code); ?></td><td><?php echo esc_html($c->order_id); ?></td><td><?php echo esc_html($c->customer_email); ?></td><td><?php echo esc_html($c->mac_address); ?></td><td><?php echo esc_html($c->created_at); ?></td></tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="6">No assigned codes.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div style="background:#fff;padding:20px;border:1px solid #ccc;margin-bottom:20px;">
                <h2>All Assigned Codes</h2>
                <table class="widefat">
                    <thead><tr><th>ID</th><th>Code</th><th>Order ID</th><th>Customer Email</th><th>MAC Address</th><th>Currently Active</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php if ($all_used_codes): foreach ($all_used_codes as $c): ?>
                        <tr style="background:<?php echo $c->activated ? '#d4edda' : '#fff3cd'; ?>;">
                            <td><?php echo esc_html($c->id); ?></td>
                            <td><?php echo esc_html($c->code); ?></td>
                            <td><?php echo esc_html($c->order_id); ?></td>
                            <td><?php echo esc_html($c->customer_email); ?></td>
                            <td><?php echo esc_html($c->mac_address); ?></td>
                            <td><?php echo $c->activated ? 'Yes' : 'No'; ?></td>
                            <td><?php echo esc_html($c->created_at); ?></td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="7">No assigned codes.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function assign_license_code($order_id) {
        global $wpdb;

        try {
            $order = wc_get_order($order_id);
            if (!$order) {
                return;
            }

            $existing_code = $order->get_meta('_lkm_license_code');
            if (!empty($existing_code)) {
                return;
            }

            $app_id = $this->get_app_id_for_order($order);

            $code_row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE used = 0 AND app_id = %d ORDER BY RAND() LIMIT 1', $this->table_name, $app_id));
            
            if ($code_row) {
                $wpdb->update($this->table_name, array('used' => 1, 'order_id' => $order_id), array('id' => $code_row->id));
                $order->update_meta_data('_lkm_license_code', $code_row->code);
                $order->save();
            }
        } catch (\Throwable $e) {
            // Ignore: license assignment must never break checkout.
        }
    }

    public function get_app_id_for_order($order) {
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            if ($product_id) {
                $app_id = get_post_meta($product_id, '_lkm_app_id', true);
                if (!empty($app_id)) {
                    return intval($app_id);
                }
            }
        }
        return 1;
    }

    public function get_current_admin_app() {
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';

        if (strpos($page, 'atv-license-manager-app-') === 0) {
            $slug = substr($page, strlen('atv-license-manager-app-'));
            $app = $this->get_app_by_slug($slug);
            if ($app) {
                return $app;
            }
        }

        $apps = $this->get_apps();
        return !empty($apps) ? $apps[0] : null;
    }

    public function add_product_app_metabox() {
        add_meta_box('atv_license_manager_app_metabox', 'License Key App', array($this, 'render_product_app_metabox'), 'product', 'side', 'default');
    }

    public function render_product_app_metabox($post) {
        wp_nonce_field('atv_license_manager_product_app_nonce', 'atv_license_manager_product_app_nonce_field');
        $current = get_post_meta($post->ID, '_lkm_app_id', true);
        $apps = $this->get_apps();
        ?>
        <label for="atv_license_manager_app_id"><strong>Select App</strong></label>
        <p class="description">License codes assigned to orders for this product will come from this app's pool.</p>
        <select name="atv_license_manager_app_id" id="atv_license_manager_app_id" style="width:100%;">
            <option value="">— No app —</option>
            <?php foreach ($apps as $app): ?>
                <option value="<?php echo esc_attr($app->id); ?>" <?php selected($current, $app->id); ?>><?php echo esc_html($app->name); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public function save_product_app_metabox($post_id) {
        if (!isset($_POST['atv_license_manager_product_app_nonce_field']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['atv_license_manager_product_app_nonce_field'])), 'atv_license_manager_product_app_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (isset($_POST['atv_license_manager_app_id'])) {
            update_post_meta($post_id, '_lkm_app_id', intval($_POST['atv_license_manager_app_id']));
        }
    }

    public function show_license_code_thankyou($order_id) {
        $order = wc_get_order($order_id);
        if ($order) {
            $code = $order->get_meta('_lkm_license_code');
            if ($code) {
                echo '<div class="atvlm-thankyou"><h2>Your License Key</h2><p><strong>Key:</strong> ' . esc_html($code) . '</p></div>';
            }
        }
    }

    public function display_license_in_customer_order($order_id) {
        $order = wc_get_order($order_id);
        if ($order) {
            $code = $order->get_meta('_lkm_license_code');
            if ($code) {
                echo '<div style="margin-top:20px;padding:15px;background:#f5f5f5;border:1px solid #ddd;">';
                echo '<strong>License Key:</strong> ' . esc_html($code);
                echo '</div>';
            }
        }
    }

    public function add_license_to_email($fields, $sent_to_admin, $order) {
        if (is_a($order, 'WC_Order')) {
            $code = $order->get_meta('_lkm_license_code');
            if ($code) {
                $fields['license_key'] = array(
                    'label' => __('License Key', 'atv-license-manager-for-woocommerce'),
                    'value' => $code,
                );
            }
        }
        return $fields;
    }

    public function add_license_to_wc_emails($order, $sent_to_admin, $plain_text, $email) {
        if (!$order || !is_a($order, 'WC_Order')) return;

        $code = $order->get_meta('_lkm_license_code');
        if (empty($code)) return;

        if ($plain_text) {
            echo "\n============================================\n";
            echo "YOUR LICENSE KEY\n";
            echo "============================================\n";
            echo esc_html($code) . "\n\n";
        } else {
            echo '<div style="margin:20px 0;">';
            echo '<div style="background:#f5f5f5;padding:20px;border-radius:5px;text-align:center;">';
            echo '<h2 style="margin:0 0 10px;">Your License Key</h2>';
            echo '<p style="font-size:22px;font-weight:bold;margin:0;letter-spacing:2px;">' . esc_html($code) . '</p>';
            echo '</div>';
            echo '</div>';
        }
    }

    public function override_email_templates($template, $template_name, $template_path) {
        if (in_array($template_name, array('emails/customer-completed-order.php', 'emails/customer-processing-order.php'))) {
            $plugin_template = plugin_dir_path(__FILE__) . 'templates/' . $template_name;
            if (file_exists($plugin_template)) {
                return $plugin_template;
            }
        }
        return $template;
    }

    public function show_license_in_downloads() {
        $customer = WC()->customer;
        if (!$customer) return;
        
        $user_id = $customer->get_id();
        if (!$user_id) return;
        
        $args = array(
            'customer' => $user_id,
            'status' => 'completed',
            'limit' => -1
        );
        $orders = wc_get_orders($args);
        
        foreach ($orders as $order) {
            $code = $order->get_meta('_lkm_license_code');
            if ($code) {
                echo '<div class="atvlm-download-key" style="margin-top:20px;padding:15px;background:#f5f5f5;border:1px solid #ddd;">';
                echo '<strong>License Key:</strong> ' . esc_html($code);
                echo '</div>';
                break;
            }
        }
    }

    public function generate_unique_code($length = 24) {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $characters[random_int(0, strlen($characters) - 1)];
        }
        return $code;
    }

    public function ajax_generate_codes() {
        global $wpdb;

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'atv_license_manager_generate_codes_nonce')) {
            wp_send_json_error(array('message' => 'Invalid nonce'));
        }

        $count = isset($_POST['count']) ? intval($_POST['count']) : 1;
        if ($count < 1 || $count > 500) {
            wp_send_json_error(array('message' => 'Count must be between 1 and 500'));
        }

        $generated = array();
        $attempts = 0;
        $max_attempts = $count * 3;

        while (count($generated) < $count && $attempts < $max_attempts) {
            $code = $this->generate_unique_code(24);
            $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE code = %s', $this->table_name, $code));
            if (!$existing && !in_array($code, $generated)) {
                $generated[] = $code;
            }
            $attempts++;
        }

        wp_send_json_success(array('codes' => $generated));
    }

    public function register_rest_api() {
        // 'lkm/v1' is the legacy namespace, kept for deployed desktop apps that call /wp-json/lkm/v1/validate.
        foreach (array('atv-license-manager/v1', 'lkm/v1') as $rest_namespace) {
            register_rest_route($rest_namespace, '/validate/(?P<app_slug>[a-z0-9-]+)', array(
                'methods'  => 'POST',
                'callback' => array($this, 'handle_license_validation'),
                'permission_callback' => '__return_true',
            ));
            register_rest_route($rest_namespace, '/validate', array(
                'methods'  => 'POST',
                'callback' => array($this, 'handle_license_validation'),
                'permission_callback' => '__return_true',
            ));
        }
    }

    public function handle_license_validation($request) {
        global $wpdb;

        $params     = $request->get_json_params();
        $key        = isset($params['key']) ? trim($params['key']) : '';
        $mac_address = isset($params['mac_address']) ? trim($params['mac_address']) : '';
        $delete     = isset($params['delete']) ? (bool) $params['delete'] : false;

        $app_slug = isset($params['app']) ? sanitize_title($params['app']) : '';
        if (empty($app_slug) && isset($params['app_slug'])) {
            $app_slug = sanitize_title($params['app_slug']);
        }
        if (empty($app_slug) && isset($request['app_slug'])) {
            $app_slug = sanitize_title($request['app_slug']);
        }

        $app = $this->get_app_by_slug($app_slug);
        if (!$app) {
            $apps = $this->get_apps();
            $app = !empty($apps) ? $apps[0] : null;
        }
        if (!$app) {
            return new WP_REST_Response(array('success' => false, 'message' => 'No app configured'), 200);
        }
        $app_id = intval($app->id);

        if (empty($key)) {
            return new WP_REST_Response(array('success' => false, 'message' => 'No key provided'), 200);
        }

        if ($delete) {
            $existing = $wpdb->get_row($wpdb->prepare('SELECT id FROM %i WHERE code = %s AND used = 1 AND app_id = %d', $this->table_name, $key, $app_id));
            if ($existing) {
                $wpdb->update($this->table_name, array('activated' => 0), array('id' => $existing->id));
                return new WP_REST_Response(array('success' => true, 'message' => 'License deactivated successfully'), 200);
            }
            return new WP_REST_Response(array('success' => false, 'message' => 'Key not found'), 200);
        }

        $row = $wpdb->get_row($wpdb->prepare('SELECT id, used, activated, mac_address FROM %i WHERE code = %s AND app_id = %d', $this->table_name, $key, $app_id));

        if (!$row) {
            return new WP_REST_Response(array('success' => false, 'message' => 'Invalid license key'), 200);
        }

        if ($row->used == 0) {
            return new WP_REST_Response(array('success' => false, 'message' => 'This key has not been assigned yet'), 200);
        }

        if ($row->activated == 1) {
            if (!empty($mac_address) && $row->mac_address === $mac_address) {
                return new WP_REST_Response(array('success' => true, 'message' => 'License activated successfully'), 200);
            }
            return new WP_REST_Response(array('success' => false, 'message' => 'This key has already been activated on another machine'), 200);
        }

        $wpdb->update($this->table_name, array('activated' => 1, 'mac_address' => $mac_address), array('id' => $row->id));

        return new WP_REST_Response(array('success' => true, 'message' => 'License activated successfully'), 200);
    }

}

add_action('plugins_loaded', array('ATV_License_Manager', 'run'));

} // end if (!class_exists('ATV_License_Manager'))
