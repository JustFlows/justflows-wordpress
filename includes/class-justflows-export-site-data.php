<?php
/**
 * Builds `site.json`: what a WordPress export (WXR) leaves out.
 *
 * @package JustflowsExport
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects site settings, reading settings, menus, resolved theme styles and
 * template markup, plus the list of files (logo, favicon, fonts, theme images)
 * the package must carry next to `site.json`.
 */
class Justflows_Export_Site_Data {

	/** Deepest pattern / template-part nesting that is expanded. */
	const MAX_DEPTH = 8;

	/** Most menu items kept per menu, all levels together. */
	const MAX_MENU_ITEMS = 500;

	/**
	 * Files to put in the zip: path inside the zip => absolute path on disk.
	 *
	 * @var array<string, string>
	 */
	private $files = array();

	/**
	 * Menus collected from classic menus and navigation blocks, keyed by menu key.
	 *
	 * @var array<string, array>
	 */
	private $menus = array();

	/**
	 * Number of navigation blocks seen in templates, for unique keys.
	 *
	 * @var int
	 */
	private $nav_count = 0;

	/**
	 * Build the data.
	 *
	 * @return array{data: array, files: array<string, string>}
	 */
	public function build() {
		$this->files     = array();
		$this->menus     = array();
		$this->nav_count = 0;

		$theme = wp_get_theme();
		$block = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		$data = array(
			'format'    => 'justflows-wordpress-export',
			'version'   => JUSTFLOWS_EXPORT_SCHEMA,
			'generator' => array(
				'plugin'    => JUSTFLOWS_EXPORT_VERSION,
				'wordpress' => get_bloginfo( 'version' ),
				'createdAt' => gmdate( 'c' ),
			),
			'site'      => $this->site(),
			'theme'     => array(
				'name'       => $theme->get( 'Name' ),
				'stylesheet' => get_stylesheet(),
				'template'   => get_template(),
				'blockTheme' => $block,
				'urls'       => array_values( array_unique( array( get_stylesheet_directory_uri(), get_template_directory_uri() ) ) ),
			),
			'reading'   => $this->reading(),
			'styles'    => $this->styles(),
		);

		$this->classic_menus();
		if ( $block ) {
			$data['templates'] = $this->templates();
		} else {
			$data['classic'] = $this->classic();
		}
		$data['menus'] = array_values( $this->menus );
		$data['files'] = array(
			'themeAssets' => $this->theme_assets( $data ),
		);

		return array(
			'data'  => $data,
			'files' => $this->files,
		);
	}

	/**
	 * Site title, tagline, language, logo, favicon and permalinks.
	 *
	 * @return array
	 */
	private function site() {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( ! $logo_id ) {
			$logo_id = (int) get_option( 'site_logo' );
		}
		return array(
			'title'              => get_bloginfo( 'name' ),
			'tagline'            => get_bloginfo( 'description' ),
			'language'           => get_bloginfo( 'language' ),
			'url'                => home_url( '/' ),
			'permalinkStructure' => (string) get_option( 'permalink_structure' ),
			'logo'               => $this->attachment_file( $logo_id, 'site/logo' ),
			'favicon'            => $this->attachment_file( (int) get_option( 'site_icon' ), 'site/favicon' ),
		);
	}

	/**
	 * Front page and blog page.
	 *
	 * @return array
	 */
	private function reading() {
		$show = get_option( 'show_on_front' ) === 'page' ? 'page' : 'posts';
		return array(
			'showOnFront'  => $show,
			'frontPage'    => 'page' === $show && get_option( 'page_on_front' ) ? (string) get_option( 'page_on_front' ) : null,
			'postsPage'    => 'page' === $show && get_option( 'page_for_posts' ) ? (string) get_option( 'page_for_posts' ) : null,
			'postsPerPage' => (int) get_option( 'posts_per_page' ),
		);
	}

	/**
	 * Resolved global settings and styles (theme.json merged with the user's edits).
	 *
	 * @return array
	 */
	private function styles() {
		$settings = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings() : array();
		$styles   = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();

		$families = array();
		foreach ( $this->by_origin( $settings['typography']['fontFamilies'] ?? array() ) as $family ) {
			$families[] = $this->font_family( $family );
		}

		return array(
			'palette'      => $this->by_origin( $settings['color']['palette'] ?? array() ),
			'gradients'    => $this->by_origin( $settings['color']['gradients'] ?? array() ),
			'fontFamilies' => $families,
			'fontSizes'    => $this->by_origin( $settings['typography']['fontSizes'] ?? array() ),
			'spacingSizes' => $this->by_origin( $settings['spacing']['spacingSizes'] ?? array() ),
			'layout'       => array(
				'contentSize' => $settings['layout']['contentSize'] ?? null,
				'wideSize'    => $settings['layout']['wideSize'] ?? null,
			),
			'global'       => array(
				'color'      => $styles['color'] ?? new stdClass(),
				'typography' => $styles['typography'] ?? new stdClass(),
				'spacing'    => $styles['spacing'] ?? new stdClass(),
				'elements'   => array_intersect_key(
					$styles['elements'] ?? array(),
					array_flip( array( 'link', 'button', 'heading', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) )
				),
			),
		);
	}

	/**
	 * Merge presets from every origin; a later origin (theme, then the user's own)
	 * wins for the same slug, as in WordPress.
	 *
	 * @param array $by_origin Presets keyed by origin (default, theme, custom), or a plain list.
	 * @return array
	 */
	private function by_origin( $by_origin ) {
		if ( ! is_array( $by_origin ) ) {
			return array();
		}
		if ( isset( $by_origin[0] ) ) {
			return array_values( $by_origin );
		}
		$merged = array();
		foreach ( array( 'default', 'blocks', 'theme', 'custom' ) as $origin ) {
			foreach ( (array) ( $by_origin[ $origin ] ?? array() ) as $preset ) {
				if ( ! is_array( $preset ) || empty( $preset['slug'] ) ) {
					continue;
				}
				$preset['origin']           = $origin;
				$merged[ $preset['slug'] ] = $preset;
			}
		}
		return array_values( $merged );
	}

	/**
	 * A font family with its font files copied into the package.
	 *
	 * @param array $family Font family preset.
	 * @return array
	 */
	private function font_family( $family ) {
		$faces = array();
		foreach ( (array) ( $family['fontFace'] ?? array() ) as $face ) {
			$sources = array();
			foreach ( (array) ( $face['src'] ?? array() ) as $src ) {
				$path = $this->font_path( (string) $src );
				if ( $path ) {
					$name                        = 'fonts/' . sanitize_file_name( wp_basename( $path ) );
					$this->files[ $name ]        = $path;
					$sources[]                   = $name;
				}
			}
			if ( $sources ) {
				$faces[] = array(
					'fontFamily'  => $face['fontFamily'] ?? ( $family['name'] ?? '' ),
					'fontWeight'  => (string) ( $face['fontWeight'] ?? '400' ),
					'fontStyle'   => (string) ( $face['fontStyle'] ?? 'normal' ),
					'fontDisplay' => (string) ( $face['fontDisplay'] ?? 'swap' ),
					'src'         => $sources,
				);
			}
		}
		return array(
			'slug'       => $family['slug'] ?? '',
			'name'       => $family['name'] ?? '',
			'fontFamily' => $family['fontFamily'] ?? '',
			'origin'     => $family['origin'] ?? '',
			'fontFace'   => $faces,
		);
	}

	/**
	 * The file on disk behind a font source: `file:./…` in the theme, or a URL in
	 * the uploads or font folders. Anything else (such as a remote URL) is skipped.
	 *
	 * @param string $src Font source.
	 * @return string|null
	 */
	private function font_path( $src ) {
		if ( 0 === strpos( $src, 'file:./' ) ) {
			$path = get_theme_file_path( substr( $src, 7 ) );
			return $this->inside( $path, array( get_stylesheet_directory(), get_template_directory() ) );
		}
		return $this->url_to_path( $src );
	}

	/**
	 * A URL on this site (uploads, fonts or theme folders) as a readable file, or null.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	private function url_to_path( $url ) {
		$url   = strtok( $url, '?#' );
		$roots = array(
			get_stylesheet_directory_uri() => get_stylesheet_directory(),
			get_template_directory_uri()   => get_template_directory(),
		);
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) ) {
			$roots[ $uploads['baseurl'] ] = $uploads['basedir'];
		}
		if ( function_exists( 'wp_get_font_dir' ) ) {
			$fonts = wp_get_font_dir();
			if ( ! empty( $fonts['url'] ) ) {
				$roots[ $fonts['url'] ] = $fonts['path'];
			}
		}
		foreach ( $roots as $base_url => $base_dir ) {
			foreach ( array( $base_url, set_url_scheme( $base_url, 'http' ), set_url_scheme( $base_url, 'https' ) ) as $candidate ) {
				$candidate = trailingslashit( $candidate );
				if ( 0 === strpos( $url, $candidate ) ) {
					$relative = rawurldecode( substr( $url, strlen( $candidate ) ) );
					return $this->inside( trailingslashit( $base_dir ) . $relative, array( $base_dir ) );
				}
			}
		}
		return null;
	}

	/**
	 * The real path of a file when it is a readable file inside one of the roots.
	 *
	 * @param string   $path  Path.
	 * @param string[] $roots Allowed folders.
	 * @return string|null
	 */
	private function inside( $path, $roots ) {
		$real = realpath( $path );
		if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) ) {
			return null;
		}
		foreach ( $roots as $root ) {
			$root = realpath( $root );
			if ( $root && 0 === strpos( $real, trailingslashit( $root ) ) ) {
				return $real;
			}
		}
		return null;
	}

	/**
	 * Copy an attachment's file into the package.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $name Path in the zip, without extension.
	 * @return string|null Path in the zip.
	 */
	private function attachment_file( $id, $name ) {
		if ( ! $id ) {
			return null;
		}
		$path = get_attached_file( $id );
		$real = $path ? realpath( $path ) : false;
		if ( ! $real || ! is_file( $real ) ) {
			return null;
		}
		$ext = strtolower( pathinfo( $real, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico' ), true ) ) {
			return null;
		}
		$zip_path                 = $name . '.' . $ext;
		$this->files[ $zip_path ] = $real;
		return $zip_path;
	}

	/**
	 * Classic menus with the theme locations they fill.
	 */
	private function classic_menus() {
		$locations  = get_nav_menu_locations();
		$registered = get_registered_nav_menus();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id, array( 'update_post_term_cache' => false ) );
			$filled = array();
			foreach ( $locations as $location => $menu_id ) {
				if ( (int) $menu_id === (int) $menu->term_id ) {
					$filled[] = array(
						'slug'  => $location,
						'label' => $registered[ $location ] ?? $location,
					);
				}
			}
			$this->menus[ 'menu-' . $menu->term_id ] = array(
				'key'       => 'menu-' . $menu->term_id,
				'name'      => $menu->name,
				'slug'      => $menu->slug,
				'source'    => 'menu',
				'locations' => $filled,
				'items'     => $this->menu_tree( is_array( $items ) ? $items : array() ),
			);
		}
	}

	/**
	 * Classic menu items as a nested tree.
	 *
	 * @param WP_Post[] $items Menu items.
	 * @return array
	 */
	private function menu_tree( $items ) {
		$nodes    = array();
		$children = array();
		foreach ( array_slice( $items, 0, self::MAX_MENU_ITEMS ) as $item ) {
			$nodes[ $item->ID ] = array(
				'title'    => html_entity_decode( (string) $item->title, ENT_QUOTES, 'UTF-8' ),
				'type'     => (string) $item->type,
				'object'   => (string) $item->object,
				'objectId' => (string) $item->object_id,
				'url'      => (string) $item->url,
				'target'   => '_blank' === $item->target ? '_blank' : '',
			);
			$children[ (int) $item->menu_item_parent ][] = $item->ID;
		}
		/** Items arrive sorted by menu order, so children keep their order. */
		$build = function ( $parent, $depth ) use ( &$build, &$nodes, &$children ) {
			$out = array();
			foreach ( $children[ $parent ] ?? array() as $id ) {
				$node             = $nodes[ $id ];
				$node['children'] = $depth < 8 ? $build( $id, $depth + 1 ) : array();
				$out[]            = $node;
			}
			return $out;
		};
		return $build( 0, 1 );
	}

	/**
	 * Block-theme template markup with patterns and template parts expanded and
	 * every navigation block tagged with the menu it shows.
	 *
	 * @return array
	 */
	private function templates() {
		$out = array();
		foreach ( array( 'header', 'footer' ) as $part ) {
			$template    = get_block_template( get_stylesheet() . '//' . $part, 'wp_template_part' );
			$out[ $part ] = $template ? $this->resolve_markup( (string) $template->content, $part ) : null;
		}
		/**
		 * The front page's own template. With a static front page, the page's
		 * content is the front page and only a `front-page` template changes
		 * that; with the latest posts, `front-page`, `home` or `index` lays it out.
		 */
		$front = null;
		$slugs = 'page' === get_option( 'show_on_front' ) ? array( 'front-page' ) : array( 'front-page', 'home', 'index' );
		foreach ( $slugs as $slug ) {
			$template = get_block_template( get_stylesheet() . '//' . $slug, 'wp_template' );
			if ( $template && '' !== trim( (string) $template->content ) ) {
				$front = array(
					'slug'    => $slug,
					'content' => $this->resolve_markup( (string) $template->content, 'front' ),
				);
				break;
			}
		}
		$out['frontPage'] = $front;
		return $out;
	}

	/**
	 * Expand patterns and template parts, tag navigation blocks.
	 *
	 * @param string $markup Block markup.
	 * @param string $where  Where the markup is used, for menu names.
	 * @return string
	 */
	private function resolve_markup( $markup, $where ) {
		$blocks = $this->resolve_blocks( parse_blocks( $markup ), $where, 0 );
		return serialize_blocks( $blocks );
	}

	/**
	 * Recursive part of {@see resolve_markup()}.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $where  Where the markup is used.
	 * @param int    $depth  Nesting depth.
	 * @return array
	 */
	private function resolve_blocks( $blocks, $where, $depth ) {
		$out = array();
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? null;
			if ( 'core/pattern' === $name && $depth < self::MAX_DEPTH ) {
				$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $block['attrs']['slug'] ?? '' );
				if ( $pattern && ! empty( $pattern['content'] ) ) {
					foreach ( $this->resolve_blocks( parse_blocks( $pattern['content'] ), $where, $depth + 1 ) as $inner ) {
						$out[] = $inner;
					}
				}
				continue;
			}
			if ( 'core/template-part' === $name && $depth < self::MAX_DEPTH ) {
				$slug = $block['attrs']['slug'] ?? '';
				/** The header and footer are exported once, on their own; a template only points at them. */
				if ( in_array( $slug, array( 'header', 'footer' ), true ) ) {
					$out[] = $block;
					continue;
				}
				$template = $slug ? get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) : null;
				if ( $template ) {
					$block['attrs']['justflowsResolved'] = true;
					$block['innerBlocks']                = $this->resolve_blocks( parse_blocks( (string) $template->content ), $slug, $depth + 1 );
					$block['innerContent']               = array_fill( 0, count( $block['innerBlocks'] ), null );
				}
				$out[] = $block;
				continue;
			}
			if ( 'core/navigation' === $name ) {
				$block['attrs']['justflowsMenu'] = $this->navigation_menu( $block, $where );
				$block['innerBlocks']            = array();
				$block['innerContent']           = array();
				$out[]                           = $block;
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->resolve_blocks( $block['innerBlocks'], $where, $depth );
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * The menu a navigation block shows, added to the menu list; returns its key.
	 *
	 * @param array  $block Navigation block.
	 * @param string $where Where it is used.
	 * @return string
	 */
	private function navigation_menu( $block, $where ) {
		$ref = (int) ( $block['attrs']['ref'] ?? 0 );
		if ( ! $ref && empty( $block['innerBlocks'] ) ) {
			$ref = $this->fallback_navigation();
		}
		if ( $ref ) {
			$key = 'nav-' . $ref;
			if ( ! isset( $this->menus[ $key ] ) ) {
				$post                 = get_post( $ref );
				$this->menus[ $key ]  = array(
					'key'       => $key,
					'name'      => $post && $post->post_title ? $post->post_title : __( 'Navigation', 'justflows-export' ),
					'slug'      => $post ? $post->post_name : $key,
					'source'    => 'navigation',
					'locations' => array(),
					'items'     => $post ? $this->navigation_items( parse_blocks( $post->post_content ), 0 ) : array(),
				);
			}
			if ( ! in_array( $where, wp_list_pluck( $this->menus[ $key ]['locations'], 'slug' ), true ) ) {
				$this->menus[ $key ]['locations'][] = array( 'slug' => $where, 'label' => $where );
			}
			return $key;
		}

		++$this->nav_count;
		$label = $block['attrs']['ariaLabel'] ?? '';
		$key   = $where . '-' . $this->nav_count;
		$items = empty( $block['innerBlocks'] ) ? $this->page_list_items() : $this->navigation_items( $block['innerBlocks'], 0 );
		$this->menus[ $key ] = array(
			'key'       => $key,
			'name'      => $label ? $label : ucfirst( $where ) . ' ' . $this->nav_count,
			'slug'      => sanitize_title( $label ? $label : $key ),
			'source'    => empty( $block['innerBlocks'] ) ? 'pages' : 'template',
			'locations' => array( array( 'slug' => $where, 'label' => $where ) ),
			'items'     => $items,
		);
		return $key;
	}

	/**
	 * What WordPress shows for a navigation block without a menu: the most
	 * recently published navigation menu, or else a list of pages (0).
	 *
	 * @return int
	 */
	private function fallback_navigation() {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		return $posts ? (int) $posts[0] : 0;
	}

	/**
	 * Navigation inner blocks as menu items.
	 *
	 * @param array $blocks Inner blocks.
	 * @param int   $depth  Depth.
	 * @return array
	 */
	private function navigation_items( $blocks, $depth ) {
		$items = array();
		foreach ( $blocks as $block ) {
			$name  = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();
			if ( 'core/page-list' === $name ) {
				foreach ( $this->page_list_items() as $item ) {
					$items[] = $item;
				}
				continue;
			}
			if ( 'core/home-link' === $name ) {
				$items[] = array(
					'title'    => $attrs['label'] ?? __( 'Home', 'justflows-export' ),
					'type'     => 'custom',
					'object'   => 'custom',
					'objectId' => '',
					'url'      => home_url( '/' ),
					'target'   => '',
					'children' => array(),
				);
				continue;
			}
			if ( 'core/navigation-link' !== $name && 'core/navigation-submenu' !== $name ) {
				continue;
			}
			$kind    = $attrs['kind'] ?? 'custom';
			$items[] = array(
				'title'    => wp_strip_all_tags( (string) ( $attrs['label'] ?? '' ) ),
				'type'     => 'post-type' === $kind ? 'post_type' : ( 'taxonomy' === $kind ? 'taxonomy' : 'custom' ),
				'object'   => (string) ( $attrs['type'] ?? 'custom' ),
				'objectId' => isset( $attrs['id'] ) ? (string) $attrs['id'] : '',
				'url'      => (string) ( $attrs['url'] ?? '' ),
				'target'   => ! empty( $attrs['opensInNewTab'] ) ? '_blank' : '',
				'children' => $depth < 8 && ! empty( $block['innerBlocks'] ) ? $this->navigation_items( $block['innerBlocks'], $depth + 1 ) : array(),
			);
		}
		return $items;
	}

	/**
	 * Published pages as a nested menu, like the page list block.
	 *
	 * @return array
	 */
	private function page_list_items() {
		$pages = get_pages(
			array(
				'sort_column' => 'menu_order,post_title',
				'post_status' => 'publish',
				'number'      => self::MAX_MENU_ITEMS,
			)
		);
		$by_parent = array();
		foreach ( $pages as $page ) {
			$by_parent[ (int) $page->post_parent ][] = $page;
		}
		$build = function ( $parent, $depth ) use ( &$build, &$by_parent ) {
			$out = array();
			foreach ( $by_parent[ $parent ] ?? array() as $page ) {
				$out[] = array(
					'title'    => get_the_title( $page ),
					'type'     => 'post_type',
					'object'   => 'page',
					'objectId' => (string) $page->ID,
					'url'      => get_permalink( $page ),
					'target'   => '',
					'children' => $depth < 8 ? $build( (int) $page->ID, $depth + 1 ) : array(),
				);
			}
			return $out;
		};
		return $build( 0, 1 );
	}

	/**
	 * Classic-theme settings: theme mods that describe colours and fonts, and the
	 * Customizer's additional CSS.
	 *
	 * @return array
	 */
	private function classic() {
		$mods = get_theme_mods();
		$keep = array();
		foreach ( (array) $mods as $key => $value ) {
			if ( is_scalar( $value ) && preg_match( '/color|colour|font|background|header_text/i', (string) $key ) ) {
				$keep[ $key ] = $value;
			}
		}
		return array(
			'themeMods' => $keep,
			'customCss' => function_exists( 'wp_get_custom_css' ) ? wp_get_custom_css() : '',
		);
	}

	/**
	 * Theme images and files that content, templates or styles link to. They live
	 * in the theme folder, not in uploads, so they would break once the old site
	 * is gone.
	 *
	 * @param array $data The site data so far.
	 * @return array List of {url, path} with path inside the zip.
	 */
	private function theme_assets( $data ) {
		global $wpdb;
		$bases = array_values( array_unique( array( get_stylesheet_directory_uri(), get_template_directory_uri() ) ) );
		$found = array();
		$scan  = function ( $text ) use ( $bases, &$found ) {
			foreach ( $bases as $base ) {
				foreach ( array( $base, set_url_scheme( $base, 'http' ), set_url_scheme( $base, 'https' ) ) as $candidate ) {
					if ( false === strpos( $text, $candidate ) ) {
						continue;
					}
					if ( preg_match_all( '#' . preg_quote( $candidate, '#' ) . '/[^"\'\s)<>\\\\]+#', $text, $matches ) ) {
						foreach ( $matches[0] as $url ) {
							$found[ strtok( $url, '?#' ) ] = true;
						}
					}
				}
			}
		};

		$scan( wp_json_encode( $data ) );
		$last = 0;
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status NOT IN ('auto-draft', 'trash', 'inherit') ORDER BY ID ASC LIMIT 200",
					$last
				)
			);
			foreach ( $rows as $row ) {
				$last = (int) $row->ID;
				$scan( (string) $row->post_content );
			}
		} while ( count( $rows ) === 200 );

		$assets = array();
		foreach ( array_keys( $found ) as $url ) {
			$path = $this->url_to_path( $url );
			if ( ! $path ) {
				continue;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'woff', 'woff2', 'ttf', 'otf', 'mp4', 'webm', 'mp3', 'pdf' ), true ) ) {
				continue;
			}
			$base                     = $this->base_of( $url, $bases );
			$relative                 = wp_basename( $base ) . '/' . ltrim( substr( $url, strlen( $base ) ), '/' );
			$zip_path                 = 'theme-assets/' . preg_replace( '#[^A-Za-z0-9._/-]#', '-', rawurldecode( $relative ) );
			$this->files[ $zip_path ] = $path;
			$assets[]                 = array(
				'url'  => $url,
				'path' => $zip_path,
			);
		}
		return $assets;
	}

	/**
	 * The theme base URL a URL starts with.
	 *
	 * @param string   $url   URL.
	 * @param string[] $bases Theme base URLs.
	 * @return string
	 */
	private function base_of( $url, $bases ) {
		foreach ( $bases as $base ) {
			foreach ( array( $base, set_url_scheme( $base, 'http' ), set_url_scheme( $base, 'https' ) ) as $candidate ) {
				if ( 0 === strpos( $url, $candidate ) ) {
					return $candidate;
				}
			}
		}
		return '';
	}
}
