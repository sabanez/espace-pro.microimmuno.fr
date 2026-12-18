<?php
/*
Plugin Name: Ultimate Membership Pro Addon - Redirect Back
Plugin URI: https://www.wpindeed.com/
Description: With Redirect Back addon users will be redirected to the previous page after they have logged in or register on the website. If an unregistered user access a restricted page he will be redirected to a default redirected page. After login he will be redirected on the page he accessed initially.
Version: 1.6
Author: WPIndeed
Author URI: https://www.wpindeed.com

Text Domain: ump_rb
Domain Path: /languages
@package        Indeed Ultimate Membership Pro AddOn - Redirect Back
@author           WPIndeed Development
*/
define( 'UMP_RB_DIR', plugin_dir_path( __FILE__ ) );
define( 'UMP_RB_URL', plugin_dir_url( __FILE__ ) );

// language
add_action('plugins_loaded', 'umpRbLoadLanguage');
function umpRbLoadLanguage(){
	 load_plugin_textdomain( 'ump_rb', false, dirname(plugin_basename(__FILE__)).'/languages/' );
}

include UMP_RB_DIR . 'vendor/autoload.php';

if ( !\UmpRb\Utilities::canRun() ){
		return;
}

if ( is_admin() ){
    $umpRbAdmin = new \UmpRb\Admin\Main();
}
$umpRb = new \UmpRb\Main();
