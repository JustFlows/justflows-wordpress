<?php
/**
 * Builds the export .zip in short steps.
 *
 * @package JustflowsExport
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One export job per site at a time. Each AJAX call runs one step for a few
 * seconds, so a large uploads folder never hits a host's time limit. The work
 * folder has an unguessable name, refuses web access, and is deleted after
 * the download or after a day.
 */
class Justflows_Export_Package {

	const OPTION = 'justflows_export_job';
	const CRON   = 'justflows_export_cleanup';
	const PREFIX = 'justflows-export-';

	/** Seconds one step may run before it hands back. */
	const STEP_SECONDS = 15;

	/** Seconds a finished package is kept. */
	const KEEP_SECONDS = DAY_IN_SECONDS;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_justflows_export_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'admin_post_justflows_export_download', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_justflows_export_discard', array( __CLASS__, 'discard' ) );
		add_action( self::CRON, array( __CLASS__, 'remove_all' ) );
	}

	/**
	 * Who may export: administrators only.
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_options' ) && current_user_can( 'export' );
	}

	/**
	 * The current job, or null.
	 *
	 * @return array|null
	 */
	public static function job() {
		$job = get_option( self::OPTION );
		return is_array( $job ) && ! empty( $job['dir'] ) && is_dir( $job['dir'] ) ? $job : null;
	}

	/**
	 * Run one step: start a job, or continue the current one.
	 */
	public static function ajax_step() {
		check_ajax_referer( 'justflows_export', 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to export this site.', 'justflows-export' ) ), 403 );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_send_json_error( array( 'message' => __( 'This server has no PHP zip support (ZipArchive). Ask your host to turn it on.', 'justflows-export' ) ), 500 );
		}

		$job = self::job();
		if ( ! empty( $_POST['start'] ) ) {
			self::remove_all();
			$job = self::start( ! empty( $_POST['uploads'] ) );
		}
		if ( ! $job ) {
			wp_send_json_error( array( 'message' => __( 'No export is running. Start a new one.', 'justflows-export' ) ), 409 );
		}

		try {
			$job = self::run( $job );
		} catch ( Throwable $e ) {
			$job['status'] = 'failed';
			$job['error']  = $e->getMessage();
			update_option( self::OPTION, $job, false );
		}
		wp_send_json_success( self::public_state( $job ) );
	}

	/**
	 * What the admin page shows about a job.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public static function public_state( $job ) {
		return array(
			'status' => $job['status'],
			'step'   => $job['step'],
			'done'   => (int) $job['done'],
			'total'  => (int) $job['total'],
			'error'  => $job['error'] ?? '',
			'size'   => 'done' === $job['status'] && is_file( $job['zip'] ) ? size_format( filesize( $job['zip'] ) ) : '',
		);
	}

	/**
	 * Create the work folder and the job.
	 *
	 * @param bool $uploads Include the uploads folder.
	 * @return array
	 */
	private static function start( $uploads ) {
		$base = wp_get_upload_dir()['basedir'];
		$dir  = trailingslashit( $base ) . self::PREFIX . wp_generate_password( 24, false, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RuntimeException( __( 'Could not create a folder for the export in the uploads folder.', 'justflows-export' ) );
		}
		file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		file_put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );

		$site = sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'site' );
		$job  = array(
			'dir'     => $dir,
			'zip'     => $dir . '/' . $site . '-justflows-' . gmdate( 'Y-m-d' ) . '.zip',
			'uploads' => $uploads,
			'step'    => 'content',
			'status'  => 'running',
			'done'    => 0,
			'total'   => 0,
			'cursor'  => 0,
			'created' => time(),
		);
		update_option( self::OPTION, $job, false );
		wp_clear_scheduled_hook( self::CRON );
		wp_schedule_single_event( time() + self::KEEP_SECONDS, self::CRON );
		return $job;
	}

	/**
	 * Run the job's current step for at most {@see STEP_SECONDS}.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private static function run( $job ) {
		if ( 'running' !== $job['status'] ) {
			return $job;
		}
		switch ( $job['step'] ) {
			case 'content':
				self::write_wxr( $job['dir'] . '/export.xml' );
				$job['step'] = 'site';
				break;

			case 'site':
				$built = ( new Justflows_Export_Site_Data() )->build();
				file_put_contents( $job['dir'] . '/site.json', wp_json_encode( $built['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				$zip = self::open_zip( $job['zip'], true );
				$zip->addFile( $job['dir'] . '/export.xml', 'export.xml' );
				$zip->addFile( $job['dir'] . '/site.json', 'site.json' );
				foreach ( $built['files'] as $name => $path ) {
					$zip->addFile( $path, $name );
				}
				self::close_zip( $zip );
				$job['step'] = $job['uploads'] ? 'list' : 'finish';
				break;

			case 'list':
				$job['total'] = self::list_uploads( $job['dir'] . '/uploads.txt' );
				$job['step']  = 'uploads';
				break;

			case 'uploads':
				$job = self::add_uploads( $job );
				break;

			case 'finish':
			default:
				@unlink( $job['dir'] . '/export.xml' );
				@unlink( $job['dir'] . '/site.json' );
				@unlink( $job['dir'] . '/uploads.txt' );
				$job['step']   = 'done';
				$job['status'] = 'done';
				break;
		}
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * The standard WordPress export of all content, written to a file.
	 *
	 * @param string $path File.
	 */
	private static function write_wxr( $path ) {
		require_once ABSPATH . 'wp-admin/includes/export.php';
		ob_start();
		export_wp( array( 'content' => 'all' ) );
		$xml = ob_get_clean();
		if ( ! headers_sent() ) {
			header_remove( 'Content-Disposition' );
			header_remove( 'Content-Description' );
			header_remove( 'Content-Type' );
		}
		if ( false === file_put_contents( $path, $xml ) ) {
			throw new RuntimeException( __( 'Could not write the content export.', 'justflows-export' ) );
		}
	}

	/**
	 * Write the list of upload files to add, one relative path per line.
	 *
	 * @param string $list List file.
	 * @return int Number of files.
	 */
	private static function list_uploads( $list ) {
		$base  = wp_get_upload_dir()['basedir'];
		$out   = fopen( $list, 'wb' );
		$count = 0;
		$iter  = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ),
				function ( $file ) {
					/** Never pack an export (this one or an older one) into itself. */
					return 0 !== strpos( $file->getFilename(), self::PREFIX );
				}
			)
		);
		foreach ( $iter as $file ) {
			if ( ! $file->isFile() || $file->isLink() ) {
				continue;
			}
			$relative = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $base ) ) ), '/' );
			fwrite( $out, $relative . "\n" );
			++$count;
		}
		fclose( $out );
		return $count;
	}

	/**
	 * Add upload files to the zip until the step's time is up.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private static function add_uploads( $job ) {
		$base  = wp_get_upload_dir()['basedir'];
		$lines = new SplFileObject( $job['dir'] . '/uploads.txt' );
		$lines->seek( (int) $job['cursor'] );
		$zip   = self::open_zip( $job['zip'], false );
		$until = microtime( true ) + self::STEP_SECONDS;
		while ( ! $lines->eof() && microtime( true ) < $until ) {
			$relative = rtrim( (string) $lines->current(), "\r\n" );
			$lines->next();
			++$job['cursor'];
			if ( '' === $relative ) {
				continue;
			}
			$path = $base . '/' . $relative;
			if ( is_file( $path ) && is_readable( $path ) ) {
				$zip->addFile( $path, 'uploads/' . $relative );
			}
			++$job['done'];
		}
		self::close_zip( $zip );
		if ( $lines->eof() || $job['done'] >= $job['total'] ) {
			$job['step'] = 'finish';
		}
		return $job;
	}

	/**
	 * Open the package.
	 *
	 * @param string $path   Zip file.
	 * @param bool   $create Start a new file.
	 * @return ZipArchive
	 */
	private static function open_zip( $path, $create ) {
		$zip  = new ZipArchive();
		$code = $zip->open( $path, $create ? ZipArchive::CREATE | ZipArchive::OVERWRITE : 0 );
		if ( true !== $code ) {
			/* translators: %s: ZipArchive error code. */
			throw new RuntimeException( sprintf( __( 'Could not open the export file (zip error %s).', 'justflows-export' ), (string) $code ) );
		}
		return $zip;
	}

	/**
	 * Write the package to disk.
	 *
	 * @param ZipArchive $zip Zip.
	 */
	private static function close_zip( $zip ) {
		if ( ! $zip->close() ) {
			throw new RuntimeException( __( 'Could not write the export file. The disk may be full.', 'justflows-export' ) );
		}
	}

	/**
	 * Send the finished package, then delete it.
	 */
	public static function download() {
		check_admin_referer( 'justflows_export_download' );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to export this site.', 'justflows-export' ), 403 );
		}
		$job = self::job();
		if ( ! $job || 'done' !== $job['status'] || ! is_file( $job['zip'] ) ) {
			wp_die( esc_html__( 'The export is no longer available. Build it again.', 'justflows-export' ), 404 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . wp_basename( $job['zip'] ) . '"' );
		header( 'Content-Length: ' . filesize( $job['zip'] ) );
		$handle = fopen( $job['zip'], 'rb' );
		while ( $handle && ! feof( $handle ) && ! connection_aborted() ) {
			echo fread( $handle, 1048576 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
			flush();
		}
		if ( $handle ) {
			fclose( $handle );
		}
		if ( ! connection_aborted() ) {
			self::remove_all();
		}
		exit;
	}

	/**
	 * Delete the package without downloading it.
	 */
	public static function discard() {
		check_admin_referer( 'justflows_export_discard' );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to export this site.', 'justflows-export' ), 403 );
		}
		self::remove_all();
		wp_safe_redirect( admin_url( 'tools.php?page=justflows-export' ) );
		exit;
	}

	/**
	 * Delete every export folder and the job.
	 */
	public static function remove_all() {
		$base = wp_get_upload_dir()['basedir'];
		foreach ( (array) glob( trailingslashit( $base ) . self::PREFIX . '*', GLOB_ONLYDIR ) as $dir ) {
			self::remove_dir( $dir );
		}
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Delete a folder and what it holds.
	 *
	 * @param string $dir Folder.
	 */
	private static function remove_dir( $dir ) {
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iter as $file ) {
			if ( $file->isDir() && ! $file->isLink() ) {
				@rmdir( $file->getPathname() );
			} else {
				@unlink( $file->getPathname() );
			}
		}
		@rmdir( $dir );
	}
}
