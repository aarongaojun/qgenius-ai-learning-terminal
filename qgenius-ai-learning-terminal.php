<?php
/*
Plugin Name: Qgenius AI Learning Terminal
Description: AI simulated learning terminals for code, prompts, skills, SQL, shell and agent workflow practice.
Version: 0.3.1
Author: Qgenius
License: GPLv2 or later
Text Domain: qgenius-ai-learning-terminal
*/

if (!defined('ABSPATH')) exit;

define('QAILT_PLUGIN_FILE', __FILE__);
define('QAILT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('QAILT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('QAILT_VERSION', '0.3.1');
define('QAILT_DB_VERSION', '0.1.0');

require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-installer.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-repository.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-ai-client.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-logger.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-rest.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-shortcode.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-admin.php';
require_once QAILT_PLUGIN_DIR . 'includes/class-qailt-plugin.php';

register_activation_hook(__FILE__, ['QAILT_Installer', 'activate']);
register_uninstall_hook(__FILE__, ['QAILT_Installer', 'uninstall']);

add_action('plugins_loaded', ['QAILT_Plugin', 'init']);
