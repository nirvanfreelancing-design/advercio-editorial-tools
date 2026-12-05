<?php
/**
 * Author and reporter management.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Reporter profiles are stored as the `aet_reporter` post type (title = full
 * name, content = biography, featured image = photograph) with private meta.
 *
 * Articles are credited to a reporter through the `_aet_reporter_id` post meta,
 * independently of the WordPress post author.
 */
final class Reporters {

	public const POST_TYPE = 'aet_reporter';
	public const POST_META = '_aet_reporter_id';
	public const NONCE     = 'aet_reporter_profile';

	/**
	 * Profile meta keys and types.
	 *
	 * @return array<string,string>
	 */
	public static function fields(): array {
		return array(
			'_aet_user_id'     => 'int',
			'_aet_designation' => 'text',
			'_aet_department'  => 'text',
			'_aet_email'       => 'email',
			'_aet_phone'       => 'phone',
			'_aet_social'      => 'social',
			'_aet_experience'  => 'textarea',
			'_aet_areas'       => 'text',
			'_aet_visibility'  => 'visibility',
		);
	}

	/**
	 * Supported social networks.
	 *
	 * @return array<string,string>
	 */
	public static function social_networks(): array {
		return array(
			'website'   => __( 'Website', 'advercio-editorial-tools' ),
			'x'         => __( 'X / Twitter', 'advercio-editorial-tools' ),
			'facebook'  => __( 'Facebook', 'advercio-editorial-tools' ),
			'instagram' => __( 'Instagram', 'advercio-editorial-tools' ),
			'linkedin'  => __( 'LinkedIn', 'advercio-editorial-tools' ),
			'youtube'   => __( 'YouTube', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_post_type' ) );
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( self::class, 'save_profile' ), 10, 3 );
		add_action( 'save_post', array( self::class, 'save_article_reporter' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'guard_private_profiles' ) );
		add_filter( 'the_content', array( self::class, 'profile_content' ), 20 );
		add_shortcode( 'aet_reporter', array( self::class, 'shortcode_profile' ) );
		add_shortcode( 'aet_byline', array( self::class, 'shortcode_byline' ) );
		add_filter( 'is_protected_meta', array( self::class, 'protect_meta' ), 10, 2 );
	}

	/**
	 * Register the reporter post type. All editing capabilities map to
	 * aet_manage_reporters.
	 */
	public static function register_post_type(): void {
		$public = (bool) Settings::get( 'public_profiles', true );
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Reporters', 'advercio-editorial-tools' ),
					'singular_name'      => __( 'Reporter', 'advercio-editorial-tools' ),
					'add_new'            => __( 'Add Reporter', 'advercio-editorial-tools' ),
					'add_new_item'       => __( 'Add Reporter Profile', 'advercio-editorial-tools' ),
					'edit_item'          => __( 'Edit Reporter Profile', 'advercio-editorial-tools' ),
					'new_item'           => __( 'New Reporter', 'advercio-editorial-tools' ),
					'view_item'          => __( 'View Profile', 'advercio-editorial-tools' ),
					'search_items'       => __( 'Search Reporters', 'advercio-editorial-tools' ),
					'not_found'          => __( 'No reporter profiles yet.', 'advercio-editorial-tools' ),
					'not_found_in_trash' => __( 'No reporter profiles in Trash.', 'advercio-editorial-tools' ),
					'all_items'          => __( 'Reporters', 'advercio-editorial-tools' ),
					'menu_name'          => __( 'Reporters', 'advercio-editorial-tools' ),
				),
				'public'              => $public,
				'publicly_queryable'  => $public,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => Admin::MENU_SLUG,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => apply_filters( 'aet_reporter_slug', 'reporter' ),
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'              => 'aet_manage_reporters',
					'read_post'              => 'read',
					'delete_post'            => 'aet_manage_reporters',
					'edit_posts'             => 'aet_manage_reporters',
					'edit_others_posts'      => 'aet_manage_reporters',
					'delete_posts'           => 'aet_manage_reporters',
					'publish_posts'          => 'aet_manage_reporters',
					'read_private_posts'     => 'aet_manage_reporters',
					'delete_private_posts'   => 'aet_manage_reporters',
					'delete_published_posts' => 'aet_manage_reporters',
					'delete_others_posts'    => 'aet_manage_reporters',
					'edit_private_posts'     => 'aet_manage_reporters',
					'edit_published_posts'   => 'aet_manage_reporters',
					'create_posts'           => 'aet_manage_reporters',
				),
			)
		);
	}

	/**
	 * Register the article credit meta (protected, not exposed in REST).
	 */
	public static function register_meta(): void {
		foreach ( Workflow::post_types() as $type ) {
			register_post_meta(
				$type,
				self::POST_META,
				array(
					'type'              => 'integer',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'absint',
					'auth_callback'     => static fn( $allowed, $key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
				)
			);
		}
	}

	/**
	 * Hide profile meta from the generic Custom Fields box.
	 *
	 * @param bool   $is_protected Protected.
	 * @param string $key       Meta key.
	 */
	public static function protect_meta( $is_protected, $key ) {
		return str_starts_with( (string) $key, '_aet_' ) ? true : $is_protected;
	}

	/**
	 * Meta boxes for profiles and articles.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box( 'aet-reporter-details', __( 'Reporter Details', 'advercio-editorial-tools' ), array( self::class, 'render_profile_box' ), self::POST_TYPE, 'normal', 'high' );
		foreach ( Workflow::post_types() as $type ) {
			add_meta_box( 'aet-article-reporter', __( 'Credited Reporter', 'advercio-editorial-tools' ), array( self::class, 'render_article_box' ), $type, 'side', 'default' );
		}
	}

	/**
	 * Profile details box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_profile_box( \WP_Post $post ): void {
		$data            = self::profile( $post->ID, true );
		$can_see_private = current_user_can( 'aet_view_private_contact' );
		wp_nonce_field( self::NONCE, '_aet_reporter_nonce' );
		$users = get_users(
			array(
				'fields'  => array( 'ID', 'display_name' ),
				'orderby' => 'display_name',
				'number'  => 500,
			)
		);
		include AET_PLUGIN_DIR . 'admin/views/reporter-meta-box.php';
	}

	/**
	 * Sanitize a single profile field.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function sanitize_field( string $type, $value ) {
		switch ( $type ) {
			case 'int':
				return absint( $value );
			case 'email':
				return sanitize_email( (string) $value );
			case 'phone':
				return mb_substr( (string) preg_replace( '/[^0-9+()\-\s.x]/', '', (string) $value ), 0, 40 );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'visibility':
				return 'private' === $value ? 'private' : 'public';
			case 'social':
				$out = array();
				if ( is_array( $value ) ) {
					foreach ( array_keys( self::social_networks() ) as $network ) {
						$url = isset( $value[ $network ] ) ? esc_url_raw( trim( (string) $value[ $network ] ), array( 'http', 'https' ) ) : '';
						if ( '' !== $url ) {
							$out[ $network ] = $url;
						}
					}
				}
				return $out;
			default:
				return mb_substr( sanitize_text_field( (string) $value ), 0, 200 );
		}
	}

	/**
	 * Save profile meta.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether update.
	 */
	public static function save_profile( $post_id, $post, $update ): void {
		if ( ! isset( $_POST['_aet_reporter_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_aet_reporter_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'aet_manage_reporters' ) ) {
			return;
		}

		$can_private = current_user_can( 'aet_view_private_contact' );
		$raw         = isset( $_POST['aet_reporter'] ) && is_array( $_POST['aet_reporter'] ) ? wp_unslash( $_POST['aet_reporter'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field below.
		$changed     = array();

		foreach ( self::fields() as $key => $type ) {
			if ( in_array( $key, array( '_aet_phone', '_aet_email' ), true ) && ! $can_private ) {
				continue; // Never overwrite private contact data without permission.
			}
			$short = substr( $key, 5 );
			if ( ! array_key_exists( $short, $raw ) && 'social' !== $type ) {
				continue;
			}
			$value = self::sanitize_field( $type, $raw[ $short ] ?? array() );
			$old   = get_post_meta( $post_id, $key, true );
			if ( $old !== $value ) {
				$changed[] = $short;
			}
			if ( 'social' === $type ) {
				update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( $value ) ) );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}

		if ( $changed ) {
			Activity_Log::log( $update ? 'reporter_updated' : 'reporter_created', 'reporter', (int) $post_id, array( 'fields' => $changed ) );
		}
		unset( $post );
	}

	/**
	 * Read a reporter profile as an array.
	 *
	 * @param int  $reporter_id  Reporter post ID.
	 * @param bool $with_private Include private contact details (caller must have checked permission).
	 * @return array<string,mixed>|null
	 */
	public static function profile( int $reporter_id, bool $with_private = false ): ?array {
		$post = get_post( $reporter_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$social = Util::json_list( get_post_meta( $reporter_id, '_aet_social', true ) );
		$data   = array(
			'id'          => $reporter_id,
			'name'        => get_the_title( $post ),
			'bio'         => $post->post_content,
			'user_id'     => (int) get_post_meta( $reporter_id, '_aet_user_id', true ),
			'designation' => (string) get_post_meta( $reporter_id, '_aet_designation', true ),
			'department'  => (string) get_post_meta( $reporter_id, '_aet_department', true ),
			'experience'  => (string) get_post_meta( $reporter_id, '_aet_experience', true ),
			'areas'       => (string) get_post_meta( $reporter_id, '_aet_areas', true ),
			'social'      => array_intersect_key( $social, self::social_networks() ),
			'visibility'  => 'private' === get_post_meta( $reporter_id, '_aet_visibility', true ) ? 'private' : 'public',
			'photo_id'    => (int) get_post_thumbnail_id( $reporter_id ),
			'url'         => (string) get_permalink( $reporter_id ),
			'email'       => '',
			'phone'       => '',
		);
		if ( $with_private ) {
			$data['email'] = (string) get_post_meta( $reporter_id, '_aet_email', true );
			$data['phone'] = (string) get_post_meta( $reporter_id, '_aet_phone', true );
		} elseif ( Settings::get( 'public_email', false ) && 'public' === $data['visibility'] ) {
			$data['email'] = (string) get_post_meta( $reporter_id, '_aet_email', true );
		}
		return $data;
	}

	/**
	 * Profile data safe for the current user.
	 *
	 * @param int $reporter_id Reporter ID.
	 * @return array<string,mixed>|null
	 */
	public static function profile_for_current_user( int $reporter_id ): ?array {
		return self::profile( $reporter_id, current_user_can( 'aet_view_private_contact' ) );
	}

	/**
	 * Linked WordPress user ID for a reporter profile.
	 *
	 * @param int $reporter_id Reporter ID.
	 */
	public static function linked_user( int $reporter_id ): int {
		return (int) get_post_meta( $reporter_id, '_aet_user_id', true );
	}

	/**
	 * Reporter profile linked to a user.
	 *
	 * @param int $user_id User ID.
	 */
	public static function for_user( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'meta_key'       => '_aet_user_id',
				'meta_value'     => (string) $user_id,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * All reporter profiles as id => name.
	 *
	 * @return array<int,string>
	 */
	public static function options(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => 1000,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $p ) {
			$out[ (int) $p->ID ] = $p->post_title;
		}
		return $out;
	}

	/**
	 * Departments currently in use.
	 *
	 * @return string[]
	 */
	public static function departments(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value", '_aet_department' ) );
		return array_map( 'strval', (array) $rows );
	}

	/**
	 * Reporter IDs in a department.
	 *
	 * @param string $department Department.
	 * @return int[]
	 */
	public static function in_department( string $department ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'meta_key'       => '_aet_department',
					'meta_value'     => $department,
					'fields'         => 'ids',
					'posts_per_page' => 1000,
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Reporter credited on an article.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function article_reporter( int $post_id ): int {
		return (int) get_post_meta( $post_id, self::POST_META, true );
	}

	/**
	 * Credit a reporter on an article.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $reporter_id Reporter ID (0 = remove).
	 */
	public static function set_article_reporter( int $post_id, int $reporter_id ): void {
		$old = self::article_reporter( $post_id );
		if ( $old === $reporter_id ) {
			return;
		}
		if ( $reporter_id > 0 ) {
			update_post_meta( $post_id, self::POST_META, $reporter_id );
		} else {
			delete_post_meta( $post_id, self::POST_META );
		}
		Activity_Log::log(
			'article_reporter',
			'post',
			$post_id,
			array(
				'reporter' => array(
					'from' => $old ? get_the_title( $old ) : '',
					'to'   => $reporter_id ? get_the_title( $reporter_id ) : '',
				),
			)
		);
	}

	/**
	 * Article meta box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_article_box( \WP_Post $post ): void {
		$current = self::article_reporter( $post->ID );
		wp_nonce_field( 'aet_article_reporter', '_aet_article_reporter_nonce' );
		echo '<label class="screen-reader-text" for="aet-article-reporter">' . esc_html__( 'Credited reporter', 'advercio-editorial-tools' ) . '</label>';
		echo '<select id="aet-article-reporter" name="aet_article_reporter" class="widefat">';
		echo '<option value="0">' . esc_html__( '— Same as post author —', 'advercio-editorial-tools' ) . '</option>';
		foreach ( self::options() as $id => $name ) {
			printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $current, $id, false ), esc_html( $name ) );
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Credit a newsroom reporter independently of the WordPress post author.', 'advercio-editorial-tools' ) . '</p>';
	}

	/**
	 * Save the article reporter from the meta box.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function save_article_reporter( $post_id, $post ): void {
		if ( ! isset( $_POST['_aet_article_reporter_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_aet_article_reporter_nonce'] ) ), 'aet_article_reporter' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post_id ) ) {
			return;
		}
		if ( ! Workflow::is_supported_type( $post->post_type ) || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$reporter = isset( $_POST['aet_article_reporter'] ) ? absint( $_POST['aet_article_reporter'] ) : 0;
		if ( $reporter > 0 && self::POST_TYPE !== get_post_type( $reporter ) ) {
			return;
		}
		self::set_article_reporter( (int) $post_id, $reporter );
	}

	/**
	 * List table columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['aet_designation'] = __( 'Designation', 'advercio-editorial-tools' );
				$new['aet_department']  = __( 'Department', 'advercio-editorial-tools' );
				$new['aet_user']        = __( 'WordPress user', 'advercio-editorial-tools' );
				$new['aet_visibility']  = __( 'Profile', 'advercio-editorial-tools' );
				$new['aet_articles']    = __( 'Published articles', 'advercio-editorial-tools' );
			}
		}
		return $new;
	}

	/**
	 * Render list table column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $column, $post_id ): void {
		switch ( $column ) {
			case 'aet_designation':
				echo esc_html( (string) get_post_meta( $post_id, '_aet_designation', true ) );
				break;
			case 'aet_department':
				echo esc_html( (string) get_post_meta( $post_id, '_aet_department', true ) );
				break;
			case 'aet_user':
				$uid = self::linked_user( (int) $post_id );
				echo $uid ? esc_html( Util::user_name( $uid ) ) : '—';
				break;
			case 'aet_visibility':
				$private = 'private' === get_post_meta( $post_id, '_aet_visibility', true );
				printf( '<span class="aet-badge aet-badge--%s">%s</span>', $private ? 'muted' : 'success', $private ? esc_html__( 'Private', 'advercio-editorial-tools' ) : esc_html__( 'Public', 'advercio-editorial-tools' ) );
				break;
			case 'aet_articles':
				echo (int) self::count_articles( (int) $post_id );
				break;
		}
	}

	/**
	 * Count published articles credited to a reporter.
	 *
	 * @param int $reporter_id Reporter ID.
	 */
	public static function count_articles( int $reporter_id ): int {
		$q = new \WP_Query(
			array(
				'post_type'      => Workflow::post_types(),
				'post_status'    => 'publish',
				'meta_key'       => self::POST_META,
				'meta_value'     => (string) $reporter_id,
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * Published articles credited to a reporter.
	 *
	 * @param int $reporter_id Reporter ID.
	 * @param int $limit       Limit.
	 * @return \WP_Post[]
	 */
	public static function articles( int $reporter_id, int $limit = 10 ): array {
		return get_posts(
			array(
				'post_type'      => Workflow::post_types(),
				'post_status'    => 'publish',
				'meta_key'       => self::POST_META,
				'meta_value'     => (string) $reporter_id,
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Whether a profile may be shown to the public.
	 *
	 * @param int $reporter_id Reporter ID.
	 */
	public static function is_public( int $reporter_id ): bool {
		return (bool) Settings::get( 'public_profiles', true )
			&& 'publish' === get_post_status( $reporter_id )
			&& 'private' !== get_post_meta( $reporter_id, '_aet_visibility', true );
	}

	/**
	 * 404 private profiles for visitors without permission.
	 */
	public static function guard_private_profiles(): void {
		if ( ! is_singular( self::POST_TYPE ) ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( self::is_public( $id ) || current_user_can( 'aet_manage_reporters' ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Append the profile card to single reporter pages (unless the theme
	 * provides single-aet_reporter.php and opts out via the filter).
	 *
	 * @param string $content Content.
	 */
	public static function profile_content( $content ) {
		if ( ! is_singular( self::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( ! apply_filters( 'aet_auto_profile_content', true ) ) {
			return $content;
		}
		$id = (int) get_the_ID();
		return self::render_public_profile( $id, (string) $content );
	}

	/**
	 * Public profile markup. Never includes the phone number; includes email
	 * only if the site enables public email.
	 *
	 * @param int    $reporter_id Reporter ID.
	 * @param string $bio_html    Already-filtered biography HTML.
	 */
	public static function render_public_profile( int $reporter_id, string $bio_html = '' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Used by the included template.
		$data = self::profile( $reporter_id, false );
		if ( ! $data || ( ! self::is_public( $reporter_id ) && ! current_user_can( 'aet_manage_reporters' ) ) ) {
			return '';
		}
		$data['phone'] = '';
		$articles      = self::articles( $reporter_id, (int) apply_filters( 'aet_reporter_profile_article_count', 10 ) );

		ob_start();
		do_action( 'aet_reporter_profile_before', $data );
		include AET_PLUGIN_DIR . 'assets/views/public-profile.php';
		do_action( 'aet_reporter_profile_after', $data );
		$html = (string) ob_get_clean();

		/**
		 * Filter the public reporter profile HTML.
		 *
		 * @param string $html Markup.
		 * @param array  $data Public profile data.
		 */
		return (string) apply_filters( 'aet_reporter_profile_html', $html, $data );
	}

	/**
	 * [aet_reporter id="123"] shortcode.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public static function shortcode_profile( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'aet_reporter' );
		$id   = absint( $atts['id'] );
		if ( ! $id || ! self::is_public( $id ) ) {
			return '';
		}
		$post = get_post( $id );
		return self::render_public_profile( $id, $post ? wpautop( wp_kses_post( $post->post_content ) ) : '' );
	}

	/**
	 * [aet_byline] shortcode: credited reporter for the current article.
	 */
	public static function shortcode_byline(): string {
		$post_id     = (int) get_the_ID();
		$reporter_id = $post_id ? self::article_reporter( $post_id ) : 0;
		if ( ! $reporter_id || ! self::is_public( $reporter_id ) ) {
			return '';
		}
		$data = self::profile( $reporter_id );
		if ( ! $data ) {
			return '';
		}
		return sprintf(
			'<span class="aet-byline">%s <a href="%s">%s</a>%s</span>',
			esc_html__( 'By', 'advercio-editorial-tools' ),
			esc_url( $data['url'] ),
			esc_html( $data['name'] ),
			'' !== $data['designation'] ? ', <span class="aet-byline__role">' . esc_html( $data['designation'] ) . '</span>' : ''
		);
	}
}
