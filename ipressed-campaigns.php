<?php
/**
 * Plugin Name: iPressed Campaigns
 * Description: Simple campaign tracking links, local QR codes and branded redirects.
 * Version: 1.1.2
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Plugin URI: https://web.ipressed.co.uk/campaigns/
 * Author URI: https://web.ipressed.co.uk/
 * Author: iPressed Web
 * Text Domain: ipressed-campaigns
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */
namespace IPressed\Campaigns;

if ( ! defined( 'ABSPATH' ) ) { exit; }
const VERSION = '1.1.2';
const CAPABILITY = 'manage_ipressed_campaigns';
const FILE = __FILE__;
foreach ( array( 'Settings', 'Url', 'Store', 'Redirector', 'Usage', 'Admin', 'Plugin' ) as $ipressed_campaigns_class ) {
    require_once __DIR__ . '/includes/' . $ipressed_campaigns_class . '.php';
}
register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );
Plugin::boot();
