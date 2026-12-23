<?php
/**
 * Loads WordPress and SiteReins for the tests.
 *
 * @package SiteReins
 */

$sitereins_root = dirname( __DIR__ );

if ( ! is_readable( $sitereins_root . '/vendor/autoload.php' ) ) {
	echo "Run \"composer install\" first.\n";
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $sitereins_root . '/vendor/yoast/phpunit-polyfills' );
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

require_once $sitereins_root . '/vendor/autoload.php';
require_once getenv( 'WP_PHPUNIT__DIR' ) . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $sitereins_root ) {
		require $sitereins_root . '/sitereins.php';
	}
);

require getenv( 'WP_PHPUNIT__DIR' ) . '/includes/bootstrap.php';
