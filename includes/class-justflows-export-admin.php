<?php
/**
 * Tools → Export to Justflows.
 *
 * @package JustflowsExport
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one admin screen: what goes into the package, a build button with
 * progress, and the download.
 */
class Justflows_Export_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Add the page under Tools.
	 */
	public static function menu() {
		add_management_page(
			__( 'Export to Justflows', 'justflows-export' ),
			__( 'Export to Justflows', 'justflows-export' ),
			'manage_options',
			'justflows-export',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Script for the page.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'tools_page_justflows-export' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'justflows-export', plugins_url( 'assets/admin.js', JUSTFLOWS_EXPORT_FILE ), array(), JUSTFLOWS_EXPORT_VERSION, true );
		wp_localize_script(
			'justflows-export',
			'justflowsExport',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'justflows_export' ),
				'steps'   => array(
					'content' => __( 'Exporting posts, pages and other content…', 'justflows-export' ),
					'site'    => __( 'Collecting theme styles, menus, header, footer and settings…', 'justflows-export' ),
					'list'    => __( 'Listing the uploads folder…', 'justflows-export' ),
					/* translators: 1: files added, 2: total files. */
					'uploads' => __( 'Adding uploads: %1$s of %2$s files…', 'justflows-export' ),
					'finish'  => __( 'Finishing…', 'justflows-export' ),
				),
				'failed'  => __( 'The export failed:', 'justflows-export' ),
			)
		);
	}

	/**
	 * Size of the uploads folder, measured for at most a few seconds.
	 *
	 * @return string
	 */
	private static function uploads_size() {
		$dir  = wp_get_upload_dir()['basedir'];
		$size = function_exists( 'recurse_dirsize' ) ? recurse_dirsize( $dir, null, 5 ) : null;
		if ( ! is_int( $size ) || $size <= 0 ) {
			return '';
		}
		return size_format( $size );
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! Justflows_Export_Package::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to export this site.', 'justflows-export' ) );
		}
		$job   = Justflows_Export_Package::job();
		$ready = $job && 'done' === $job['status'];
		$size  = self::uploads_size();
		$block = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export to Justflows', 'justflows-export' ); ?></h1>
			<p><?php esc_html_e( 'Builds one .zip for the Justflows WordPress importer (Settings → Tools → Import from WordPress). It holds:', 'justflows-export' ); ?></p>
			<ul style="list-style:disc;padding-inline-start:1.5em">
				<li><?php esc_html_e( 'All posts, pages and other content, in the standard WordPress export format.', 'justflows-export' ); ?></li>
				<li><?php esc_html_e( 'Your site title, tagline, logo, site icon, front page and blog page.', 'justflows-export' ); ?></li>
				<li><?php esc_html_e( 'Your menus, with the places they appear.', 'justflows-export' ); ?></li>
				<li><?php esc_html_e( "The theme's colours, fonts (with the font files), font sizes, spacing and widths.", 'justflows-export' ); ?></li>
				<?php if ( $block ) : ?>
					<li><?php esc_html_e( 'The header and footer of your theme.', 'justflows-export' ); ?></li>
				<?php else : ?>
					<li><?php esc_html_e( "Your theme's colour and font settings. A classic theme's page layouts cannot be exported; rebuild them in Justflows.", 'justflows-export' ); ?></li>
				<?php endif; ?>
				<li><?php esc_html_e( 'Images and files from the theme folder that your content or theme uses.', 'justflows-export' ); ?></li>
			</ul>
			<p><?php esc_html_e( 'Nothing is sent anywhere: the file stays on this server until you download it, and is deleted after the download or after one day.', 'justflows-export' ); ?></p>

			<div id="justflows-export-app">
				<?php if ( $ready ) : ?>
					<div class="notice notice-success inline"><p>
						<?php
						/* translators: %s: file size. */
						printf( esc_html__( 'Your export is ready (%s).', 'justflows-export' ), esc_html( size_format( filesize( $job['zip'] ) ) ) );
						?>
					</p></div>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=justflows_export_download' ), 'justflows_export_download' ) ); ?>"><?php esc_html_e( 'Download export', 'justflows-export' ); ?></a>
						<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=justflows_export_discard' ), 'justflows_export_discard' ) ); ?>"><?php esc_html_e( 'Delete and start over', 'justflows-export' ); ?></a>
					</p>
				<?php else : ?>
					<p>
						<label>
							<input type="checkbox" id="justflows-export-uploads" checked />
							<?php
							if ( $size ) {
								/* translators: %s: size of the uploads folder. */
								printf( esc_html__( 'Include the uploads folder (about %s)', 'justflows-export' ), esc_html( $size ) );
							} else {
								esc_html_e( 'Include the uploads folder', 'justflows-export' );
							}
							?>
						</label>
						<br />
						<span class="description"><?php esc_html_e( 'With the uploads folder, Justflows takes images and files from the .zip, so the old site does not need to stay online. Without it, Justflows downloads them from this site during the import.', 'justflows-export' ); ?></span>
					</p>
					<p><button type="button" class="button button-primary" id="justflows-export-start"><?php esc_html_e( 'Build export', 'justflows-export' ); ?></button></p>
					<p id="justflows-export-status" aria-live="polite"></p>
					<progress id="justflows-export-progress" max="100" value="0" style="width:100%;max-width:480px" hidden></progress>
					<p id="justflows-export-ready" hidden>
						<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=justflows_export_download' ), 'justflows_export_download' ) ); ?>"><?php esc_html_e( 'Download export', 'justflows-export' ); ?></a>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
