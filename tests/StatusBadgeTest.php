<?php
/**
 * Status badge tests.
 *
 * @package SugarCommerce\StatusBadge
 */

declare( strict_types=1 );

namespace SugarCommerce\StatusBadge\Tests;

use SugarCommerce\Plugin\Assets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\StatusBadge\StatusBadge;

/**
 * A badge is a word, a dot and a colour, and the whole library is a lookup
 * table deciding which colour.
 *
 * That makes it look too simple to test, which is exactly why it is worth
 * testing: the failure mode is not a crash, it is a refund showing green.
 * The other half is escaping. A status is a database value, and it goes
 * into a class attribute and into text.
 */
final class StatusBadgeTest extends TestCase {

	/**
	 * Forget what was registered and enqueued.
	 */
	protected function setUp(): void {
		$GLOBALS['sb_enqueued']     = [];
		$GLOBALS['sb_registered']   = [];
		// The package is served from a plugin's vendor folder, as on a site.
		$GLOBALS['wp_plugin_paths'] = [ WP_CONTENT_DIR . '/plugins/shop/vendor/sugarcommerce/status-badge' => dirname( __DIR__ ) ];
		Assets::clear_cache();
	}

	/**
	 * A status maps to the type its meaning demands.
	 *
	 * @param string $status   A status value.
	 * @param string $expected The type it should be.
	 */
	#[DataProvider( 'statusProvider' )]
	public function test_a_status_maps_to_its_type( string $status, string $expected ): void {
		$this->assertSame( $expected, ( new StatusBadge() )->get_type( $status ) );
	}

	/**
	 * One status per group, and the ones most likely to be got wrong.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function statusProvider(): array {
		return [
			'active is good'             => [ 'active', StatusBadge::SUCCESS ],
			'paid is good'               => [ 'paid', StatusBadge::SUCCESS ],
			'pending is not yet'         => [ 'pending', StatusBadge::WARNING ],
			'processing is not yet'      => [ 'processing', StatusBadge::WARNING ],
			'failed is bad'              => [ 'failed', StatusBadge::DANGER ],

			// A refund is a normal business event and still not a green
			// badge: somebody scanning orders for problems needs it to
			// stand out.
			'refunded is bad'            => [ 'refunded', StatusBadge::DANGER ],
			'new is neutral news'        => [ 'new', StatusBadge::INFO ],
			'archived is just off'       => [ 'archived', StatusBadge::DEFAULT ],
			'inactive is just off'       => [ 'inactive', StatusBadge::DEFAULT ],
			'cancelled, two ells'        => [ 'cancelled', StatusBadge::DANGER ],
			'canceled, one ell'          => [ 'canceled', StatusBadge::DANGER ],
			'on-hold with a hyphen'      => [ 'on-hold', StatusBadge::WARNING ],
			'on_hold with an underscore' => [ 'on_hold', StatusBadge::WARNING ],

			// Easy Digital Downloads says `complete`, WooCommerce
			// `completed`: one was grey beside the other's green.
			'complete is good'           => [ 'complete', StatusBadge::SUCCESS ],
			'succeeded is good'          => [ 'succeeded', StatusBadge::SUCCESS ],
			'past_due is not yet'        => [ 'past_due', StatusBadge::WARNING ],
			'past-due, hyphenated'       => [ 'past-due', StatusBadge::WARNING ],
			'disputed is bad'            => [ 'disputed', StatusBadge::DANGER ],
			'queued is neutral news'     => [ 'queued', StatusBadge::INFO ],
			'abandoned is just off'      => [ 'abandoned', StatusBadge::DEFAULT ],
		];
	}

	/**
	 * An unknown status is grey rather than a guess.
	 */
	public function test_an_unknown_status_is_grey(): void {
		$this->assertSame( StatusBadge::DEFAULT, ( new StatusBadge() )->get_type( 'flurgle' ) );
	}

	/**
	 * Case and stray spaces do not change a status.
	 */
	public function test_a_status_is_matched_loosely(): void {
		$badge = new StatusBadge();

		$this->assertSame( StatusBadge::SUCCESS, $badge->get_type( 'ACTIVE' ) );
		$this->assertSame( StatusBadge::SUCCESS, $badge->get_type( '  Active  ' ) );
	}

	/**
	 * A caller's mapping wins over a default, and adds to the rest.
	 */
	public function test_a_custom_mapping_overrides_a_default(): void {
		$badge = new StatusBadge( [ 'refunded' => 'info', 'churned' => 'danger' ] );

		$this->assertSame( StatusBadge::INFO, $badge->get_type( 'refunded' ) );
		$this->assertSame( StatusBadge::DANGER, $badge->get_type( 'churned' ) );
		$this->assertSame( StatusBadge::SUCCESS, $badge->get_type( 'active' ) );
	}

	/**
	 * A custom status written in capitals still matches.
	 *
	 * Statuses are matched in lower case, so a key that was not could
	 * never be found.
	 */
	public function test_a_custom_mapping_is_case_blind(): void {
		$this->assertSame( StatusBadge::WARNING, ( new StatusBadge( [ 'Past_Due' => 'warning' ] ) )->get_type( 'past_due' ) );
	}

	/**
	 * A custom mapping to a type that does not exist is dropped.
	 *
	 * It would draw a badge with no colour, read as a status the library
	 * does not know; the default, where there is one, is kept.
	 */
	public function test_a_custom_mapping_to_no_type_is_dropped(): void {
		$badge = new StatusBadge( [ 'paid' => 'greenish', 'odd' => 'purple' ] );

		$this->assertSame( StatusBadge::SUCCESS, $badge->get_type( 'paid' ) );
		$this->assertArrayNotHasKey( 'odd', $badge->get_map() );
	}

	/**
	 * A type can be forced for one badge without changing the map.
	 */
	public function test_a_type_can_be_overridden_for_one_badge(): void {
		$badge = new StatusBadge();

		$this->assertStringContainsString( 'wp-status-badge--danger', $badge->render( 'active', 'danger' ) );
		$this->assertSame( StatusBadge::SUCCESS, $badge->get_type( 'active' ), 'The override leaked into the map.' );
	}

	/**
	 * A machine status reads as a label, in sentence case.
	 */
	public function test_a_label_is_readable(): void {
		$this->assertSame( 'In progress', StatusBadge::format_label( 'in_progress' ) );
		$this->assertSame( 'On hold', StatusBadge::format_label( 'on-hold' ) );
		$this->assertStringContainsString( '>Awaiting payment</span>', ( new StatusBadge() )->render( 'pending', null, 'Awaiting payment' ) );
		$this->assertStringEndsWith( '</svg>Partially refunded</span>', ( new StatusBadge() )->render( 'partially_refunded' ) );
	}

	/**
	 * The markup is the pill, the glyph and the word, with the classes it always had.
	 */
	public function test_the_markup(): void {
		$this->assertMatchesRegularExpression(
			'#^<span class="wp-status-badge wp-status-badge--success"><svg class="wp-status-badge__icon" [^>]*aria-hidden="true"[^>]*><path [^>]*d="M9 12\.75 [^"]+"/></svg>Active</span>$#',
			( new StatusBadge() )->render( 'active' )
		);
	}

	/**
	 * A renderer asked for glyphs marks its badges so the glyph replaces the
	 * dot; one that was not asked leaves the dot alone.
	 */
	public function test_a_badge_with_its_glyph_drops_the_dot(): void {
		$this->assertStringStartsWith( '<span class="wp-status-badge wp-status-badge--success wp-status-badge--icon"><svg ', ( new StatusBadge( [], true ) )->render( 'active' ) );
		$this->assertStringNotContainsString( '--icon', ( new StatusBadge() )->render( 'active' ) );

		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/status-badge.css' );

		$this->assertMatchesRegularExpression( '/\.wp-status-badge--icon::before\s*\{\s*display:\s*none;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-status-badge--icon \.wp-status-badge__icon\s*\{\s*display:\s*block;/', $css );
	}

	/**
	 * One badge may carry more classes, a tooltip, an icon of its own in
	 * place of the dot and markup in place of its word; all escaped but the
	 * markup, which is the caller's.
	 */
	public function test_one_badge_is_dressed_by_its_arguments(): void {
		$html = ( new StatusBadge() )->render(
			'active',
			null,
			'Ignored',
			[
				'class'   => 'my-tag "x"',
				'title'   => 'Said "on hover"',
				'icon'    => '<svg class="mine"></svg>',
				'content' => '<a href="#">Linked</a>',
			]
		);

		$this->assertSame( '<span class="wp-status-badge wp-status-badge--success wp-status-badge--icon my-tag &quot;x&quot;" title="Said &quot;on hover&quot;"><svg class="mine"></svg><a href="#">Linked</a></span>', $html );
		$this->assertStringStartsWith( '<span class="wp-status-badge wp-status-badge--success"><svg class="wp-status-badge__icon"', ( new StatusBadge() )->render( 'active', null, null, [ 'title' => '' ] ) );
	}

	/**
	 * A badge whose word is a link reads in the badge's colour, not the
	 * admin's blue, and is underlined only when pointed at.
	 */
	public function test_a_link_in_a_badge_takes_its_colour(): void {
		$html = ( new StatusBadge() )->render( 'x', 'info', 'Subscribed', [ 'content' => '<a href="#">Subscribed</a>' ] );

		$this->assertStringContainsString( '<a href="#">Subscribed</a>', $html );

		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/status-badge.css' );

		$this->assertMatchesRegularExpression( '/\.wp-status-badge a\s*\{\s*color:\s*inherit;\s*text-decoration:\s*none;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-status-badge a:hover,\s*\.wp-status-badge a:focus\s*\{\s*text-decoration:\s*underline;/', $css );
	}

	/**
	 * A badge a size down for a list row, and a strong one for beside a
	 * title, each a class of its own the stylesheet draws; anything else
	 * asked for is the plain badge.
	 */
	public function test_a_badge_comes_small_or_strong(): void {
		$badges = new StatusBadge();

		$this->assertStringStartsWith( '<span class="wp-status-badge wp-status-badge--success wp-status-badge--small my-tag">', $badges->render( 'active', null, null, [ 'size' => 'small', 'class' => 'my-tag' ] ) );
		$this->assertStringStartsWith( '<span class="wp-status-badge wp-status-badge--info wp-status-badge--strong">', $badges->render( 'x', 'info', null, [ 'strong' => true ] ) );
		$this->assertStringStartsWith( '<span class="wp-status-badge wp-status-badge--success">', $badges->render( 'active', null, null, [ 'size' => 'huge', 'strong' => false ] ) );

		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/status-badge.css' );

		$this->assertMatchesRegularExpression( '/\.wp-status-badge--small\s*\{[^}]*font-size:\s*11px;[^}]*line-height:\s*18px;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-status-badge--strong\s*\{[^}]*border:\s*1px solid[^}]*font-weight:\s*600;/', $css );
	}

	/**
	 * Every type has its own glyph, so a type never depends on colour alone.
	 */
	public function test_every_type_has_its_own_glyph(): void {
		$badge  = new StatusBadge();
		$glyphs = [];
		$names  = [];

		foreach ( StatusBadge::get_types() as $type ) {
			preg_match( '# d="([^"]+)"#', $badge->render( 'x', $type ), $m );

			$glyphs[] = $m[1] ?? '';
			$names[]  = $badge->get_icon( $type );

			$this->assertStringStartsWith( 'heroicons-outline:', $badge->get_icon( $type ) );
		}

		$this->assertSame( $glyphs, array_unique( $glyphs ), 'Two types draw the same glyph.' );
		$this->assertNotContains( '', $glyphs );
		$this->assertSame( $names, array_unique( $names ) );
		$this->assertSame( 'heroicons-outline:minus-circle', $badge->get_icon( 'nonsense' ) );
	}

	/**
	 * A status out of a database is escaped.
	 */
	public function test_a_status_is_escaped(): void {
		$html = ( new StatusBadge() )->render( '"><script>alert(1)</script>' );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringContainsString( '&lt;b&gt;', ( new StatusBadge() )->render( 'x', null, '<b>Bold</b>' ) );
	}

	/**
	 * A forced type that is not a type is refused, for the status's own.
	 */
	public function test_a_forced_type_that_is_not_a_type_is_refused(): void {
		$html = ( new StatusBadge() )->render( 'active', '" onmouseover="alert(1)' );

		$this->assertStringNotContainsString( 'onmouseover', $html );
		$this->assertStringContainsString( 'wp-status-badge--success', $html );
	}

	/**
	 * Every mapped type is one the library can draw.
	 */
	public function test_every_mapped_type_is_a_real_type(): void {
		$this->assertSame( [], array_values( array_diff( ( new StatusBadge() )->get_map(), StatusBadge::get_types() ) ) );
	}

	/**
	 * The yes/no helpers agree with the map.
	 */
	public function test_the_type_questions(): void {
		$badge = new StatusBadge();

		$this->assertTrue( $badge->is_success( 'paid' ) );
		$this->assertTrue( $badge->is_warning( 'pending' ) );
		$this->assertTrue( $badge->is_danger( 'failed' ) );
		$this->assertTrue( $badge->is_info( 'new' ) );
		$this->assertFalse( $badge->is_success( 'failed' ) );
		$this->assertTrue( $badge->is_type( 'archived', StatusBadge::DEFAULT ) );
	}

	/**
	 * Rendering registers the stylesheet and enqueues it.
	 */
	public function test_rendering_loads_the_stylesheet(): void {
		$badge = new StatusBadge();

		$badge->render( 'active' );
		$badge->render( 'failed' );

		$registered = $GLOBALS['sb_registered'][ StatusBadge::handle() ] ?? null;

		$this->assertNotNull( $registered );
		$this->assertSame( [], $registered['deps'], 'The glyph is inline SVG: no icon font.' );
		$this->assertContains( StatusBadge::handle(), $GLOBALS['sb_enqueued'] );
	}

	/**
	 * The stylesheet's URL is worked out from where the package sits.
	 */
	public function test_the_stylesheet_url_follows_the_package(): void {
		( new StatusBadge() )->enqueue();

		$this->assertSame(
			'https://example.test/wp-content/plugins/shop/vendor/sugarcommerce/status-badge/assets/css/status-badge.css',
			$GLOBALS['sb_registered'][ StatusBadge::handle() ]['src']
		);
		$this->assertMatchesRegularExpression( '/^\d+$/', $GLOBALS['sb_registered'][ StatusBadge::handle() ]['ver'] );
	}

	/**
	 * The handle is derived from the namespace, so prefixed copies differ.
	 *
	 * Strauss renames namespaces and not strings: two plugins each bundling
	 * a copy would otherwise register one handle, and whichever loaded
	 * first would decide which CSS the other got. Checked on a copy
	 * prefixed the way Strauss does it.
	 */
	public function test_the_stylesheet_handle_is_derived_from_the_namespace(): void {
		$this->assertSame( 'sugarcommerce-status-badge', StatusBadge::handle() );
		$this->assertSame( 'myshop-vendor-sugarcommerce-status-badge', $this->prefixed_handle( 'MyShop\\Vendor\\SugarCommerce\\' ) );
	}

	/**
	 * A plugin that bundles the packages into its own Lib namespace, with the
	 * SugarCommerce segment dropped, is named for that whole namespace: two
	 * plugins of one vendor get two handles, and a one-segment Lib keeps its
	 * name.
	 */
	public function test_plugins_sharing_a_vendor_get_their_own_handle(): void {
		$fraud = $this->prefixed_handle( 'ArrayPress\\EDD\\FraudFilter\\Lib\\' );

		$this->assertSame( 'arraypress-edd-fraudfilter-lib-status-badge', $fraud );
		$this->assertNotSame( $fraud, $this->prefixed_handle( 'ArrayPress\\EDD\\SalePrices\\Lib\\' ) );
		$this->assertSame( 'playground-lib-status-badge', $this->prefixed_handle( 'Playground\\Lib\\' ) );
	}

	/**
	 * The handle of a copy of the class compiled the way Strauss prefixes it.
	 *
	 * @param string $prefix What replaces "SugarCommerce\" in the namespace.
	 *
	 * @return string
	 */
	private function prefixed_handle( string $prefix ): string {
		$copy = sys_get_temp_dir() . '/status-badge-prefixed-' . bin2hex( random_bytes( 4 ) ) . '.php';

		file_put_contents(
			$copy,
			str_replace(
				'namespace SugarCommerce\\',
				'namespace ' . $prefix,
				(string) file_get_contents( dirname( __DIR__ ) . '/src/StatusBadge.php' )
			)
		);

		try {
			require $copy;
		} finally {
			unlink( $copy );
		}

		return ( $prefix . 'StatusBadge\\StatusBadge' )::handle();
	}
}
