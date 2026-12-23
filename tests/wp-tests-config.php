<?php
/**
 * WordPress settings for the tests.
 *
 * The test suite DELETES the tables in this database on every run. Never point
 * it at the database of a real site.
 *
 * @package SiteReins
 */

$sitereins_env = static function ( $name, $fallback ) {
	$value = getenv( $name );
	return false === $value ? $fallback : $value;
};

define( 'ABSPATH', dirname( __DIR__ ) . '/vendor/roots/wordpress-no-content/' );

define( 'DB_NAME', $sitereins_env( 'SITEREINS_TEST_DB_NAME', 'sitereins_tests' ) );
define( 'DB_USER', $sitereins_env( 'SITEREINS_TEST_DB_USER', 'root' ) );
define( 'DB_PASSWORD', $sitereins_env( 'SITEREINS_TEST_DB_PASSWORD', '' ) );
define( 'DB_HOST', $sitereins_env( 'SITEREINS_TEST_DB_HOST', '127.0.0.1' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'SiteReins tests' );
define( 'WP_PHP_BINARY', PHP_BINARY );
define( 'WP_DEBUG', true );
