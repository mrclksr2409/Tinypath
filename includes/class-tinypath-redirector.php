<?php
/**
 * Front end redirects.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the requested path and redirects to the target.
 */
class Tinypath_Redirector {

	/**
	 * Redirect if the request matches a short link. Runs early on init, before the main query.
	 *
	 * @return void
	 */
	public static function maybe_redirect() {
		if ( is_admin() || wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : '';
		if ( ! in_array( $method, array( 'get', 'head' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared as a whole, only used in a prepared query.
		$parts = explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ), 2 );
		$slug  = Tinypath_Links::strip_home_path( $parts[0] );

		// Stored slugs only contain these characters, so everything else can skip the query.
		if ( null === $slug || ! preg_match( '#^[A-Za-z0-9/_.\-]{1,191}$#', $slug ) ) {
			return;
		}

		$link = Tinypath_Links::get_by_slug( $slug );
		if ( ! $link ) {
			return;
		}

		$target = $link->target_url;
		if ( $link->forward_params && isset( $parts[1] ) && '' !== $parts[1] ) {
			$target = self::append_query( $target, $parts[1] );
		}

		/**
		 * Filters the target of a short link right before the redirect.
		 *
		 * @param string $target Target URL.
		 * @param object $link   Link row.
		 */
		$target = apply_filters( 'tinypath_redirect_url', $target, $link );

		if ( 'get' === $method && self::is_countable() ) {
			Tinypath_Links::count_click( (int) $link->id );
		}

		self::redirect( $target, $link );
	}

	/**
	 * Append a raw query string, keeping existing parameters and the fragment.
	 *
	 * @param string $url   URL.
	 * @param string $query Query string.
	 * @return string
	 */
	private static function append_query( $url, $query ) {
		$parts = explode( '#', $url, 2 );
		$url   = $parts[0] . ( false === strpos( $parts[0], '?' ) ? '?' : '&' ) . $query;
		return isset( $parts[1] ) ? $url . '#' . $parts[1] : $url;
	}

	/**
	 * Whether the request is a real click (no prefetch, no bot).
	 *
	 * @return bool
	 */
	private static function is_countable() {
		$purpose = isset( $_SERVER['HTTP_SEC_PURPOSE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_PURPOSE'] ) ) : '';
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$count   = false === stripos( $purpose, 'prefetch' );

		// The lookbehind keeps phones of the brand "Cubot" countable.
		if ( $count && Tinypath_Options::get( 'ignore_bots' ) ) {
			$count = '' !== $agent && ! preg_match( '/(?<!cu)bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|headless|monitor|curl|wget|python/i', $agent );
		}

		/**
		 * Filters whether the current request increases the click counter.
		 *
		 * @param bool   $count Whether to count.
		 * @param string $agent User agent.
		 */
		return (bool) apply_filters( 'tinypath_count_click', $count, $agent );
	}

	/**
	 * Send the redirect and stop.
	 *
	 * @param string $target Target URL.
	 * @param object $link   Link row.
	 * @return void
	 */
	private static function redirect( $target, $link ) {
		// Browsers cache 301 redirects by default: clicks would not be counted and a changed target would not be noticed.
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );

		// Page cache plugins must not store the redirect either.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- common constant.
		}

		if ( $link->no_referrer ) {
			header( 'Referrer-Policy: no-referrer' );
		}

		if ( 'meta' !== $link->redirect_type ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- external targets are the purpose of the plugin, only administrators can set them.
			wp_redirect( $target, (int) $link->redirect_type, 'Tinypath' );
			exit;
		}

		header( 'Content-Type: text/html; charset=UTF-8' );
		?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="robots" content="noindex">
		<?php if ( $link->no_referrer ) : ?>
<meta name="referrer" content="no-referrer">
		<?php endif; ?>
<meta http-equiv="refresh" content="0;url=<?php echo esc_url( $target ); ?>">
<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
</head>
<body>
<p><a href="<?php echo esc_url( $target ); ?>"><?php echo esc_html( $target ); ?></a></p>
</body>
</html>
		<?php
		exit;
	}
}
