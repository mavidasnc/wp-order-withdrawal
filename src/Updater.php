<?php
/**
 * Aggiornamenti dalle release GitHub.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;
use YahnisElsts\PluginUpdateChecker\v5p7\Vcs\GitHubApi;

defined( 'ABSPATH' ) || exit;

/**
 * Propone solo gli zip allegati all'ultima release pubblicata.
 */
class Updater {

	/**
	 * Configura plugin-update-checker.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! class_exists( PucFactory::class ) ) {
			return;
		}

		$checker = PucFactory::buildUpdateChecker( 'https://github.com/mavidasnc/wp-order-withdrawal/', MVOW_FILE, 'wp-order-withdrawal' );
		$api     = $checker->getVcsApi();
		if ( ! $api instanceof GitHubApi ) {
			return;
		}
		$api->enableReleaseAssets( '/wp-order-withdrawal-[\d.]+\.zip$/', $api::REQUIRE_RELEASE_ASSETS );

		// Senza release valida non si deve ripiegare su tag o ramo.
		add_filter(
			$checker->getUniqueName( 'vcs_update_detection_strategies' ),
			static fn( array $strategies ): array => array_intersect_key( $strategies, array( $api::STRATEGY_LATEST_RELEASE => true ) )
		);
	}
}
