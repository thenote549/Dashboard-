<?php
/**
 * Core plugin class.
 *
 * @package Medical_User_Dashboard_Case_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MUDCM_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var MUDCM_Plugin
	 */
	private static $instance = null;

	/**
	 * Allowed file mime types.
	 *
	 * @var array<string,string>
	 */
	private $allowed_mimes = array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	);

	/**
	 * Case statuses.
	 *
	 * @return array<string,string>
	 */
	public static function case_statuses() {
		return array(
			'submitted'               => __( 'Submitted', 'medical-user-dashboard-case-manager' ),
			'under_review'            => __( 'Under Review', 'medical-user-dashboard-case-manager' ),
			'quote_pending'           => __( 'Quote Pending', 'medical-user-dashboard-case-manager' ),
			'quote_provided'          => __( 'Quote Provided', 'medical-user-dashboard-case-manager' ),
			'consultation_scheduled'  => __( 'Consultation Scheduled', 'medical-user-dashboard-case-manager' ),
			'completed'               => __( 'Completed', 'medical-user-dashboard-case-manager' ),
			'cancelled'               => __( 'Cancelled', 'medical-user-dashboard-case-manager' ),
		);
	}

	/**
	 * Get singleton.
	 *
	 * @return MUDCM_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_action( 'admin_init', array( $this, 'handle_frontend_post_actions' ) );
		add_action( 'template_redirect', array( $this, 'handle_frontend_post_actions' ) );
		add_action( 'template_redirect', array( $this, 'handle_auth_forms' ) );

		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_medical_case', array( $this, 'save_case_meta_boxes' ), 10, 3 );

		add_filter( 'manage_medical_case_posts_columns', array( $this, 'add_case_columns' ) );
		add_action( 'manage_medical_case_posts_custom_column', array( $this, 'render_case_columns' ), 10, 2 );

		add_action( 'transition_post_status', array( $this, 'notify_user_on_status_update' ), 10, 3 );
	}

	/**
	 * Plugin activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		$plugin = self::instance();
		$plugin->register_post_type();
		$plugin->maybe_create_default_pages();
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Register plugin CPT.
	 *
	 * @return void
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Medical Cases', 'medical-user-dashboard-case-manager' ),
			'singular_name'      => __( 'Medical Case', 'medical-user-dashboard-case-manager' ),
			'add_new'            => __( 'Add New', 'medical-user-dashboard-case-manager' ),
			'add_new_item'       => __( 'Add New Medical Case', 'medical-user-dashboard-case-manager' ),
			'edit_item'          => __( 'Edit Medical Case', 'medical-user-dashboard-case-manager' ),
			'new_item'           => __( 'New Medical Case', 'medical-user-dashboard-case-manager' ),
			'view_item'          => __( 'View Medical Case', 'medical-user-dashboard-case-manager' ),
			'search_items'       => __( 'Search Medical Cases', 'medical-user-dashboard-case-manager' ),
			'not_found'          => __( 'No medical cases found.', 'medical-user-dashboard-case-manager' ),
			'not_found_in_trash' => __( 'No medical cases found in Trash.', 'medical-user-dashboard-case-manager' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'menu_icon'          => 'dashicons-id-alt',
			'supports'           => array( 'title', 'editor', 'author' ),
			'show_in_rest'       => false,
		);

		register_post_type( 'medical_case', $args );
	}

	/**
	 * Maybe create default pages on activation.
	 *
	 * @return void
	 */
	private function maybe_create_default_pages() {
		$pages = array(
			'mud_login_page'     => array( 'title' => 'Login', 'shortcode' => '[mud_login]' ),
			'mud_register_page'  => array( 'title' => 'Register', 'shortcode' => '[mud_register]' ),
			'mud_dashboard_page' => array( 'title' => 'User Dashboard', 'shortcode' => '[mud_dashboard]' ),
			'mud_case_form_page' => array( 'title' => 'Submit Case', 'shortcode' => '[mud_case_form]' ),
			'mud_my_cases_page'  => array( 'title' => 'My Cases', 'shortcode' => '[mud_my_cases]' ),
			'mud_case_view_page' => array( 'title' => 'Case Details', 'shortcode' => '[mud_case_view]' ),
		);

		foreach ( $pages as $option_key => $page_config ) {
			$page_id = (int) get_option( $option_key, 0 );
			if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
				continue;
			}

			$existing = get_page_by_title( $page_config['title'] );
			if ( $existing ) {
				update_option( $option_key, (int) $existing->ID );
				continue;
			}

			$new_id = wp_insert_post(
				array(
					'post_title'   => $page_config['title'],
					'post_content' => $page_config['shortcode'],
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);

			if ( ! is_wp_error( $new_id ) ) {
				update_option( $option_key, (int) $new_id );
			}
		}
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		wp_register_style( 'mudcm-frontend', MUDCM_URL . 'assets/css/mudcm-frontend.css', array(), MUDCM_VERSION );
		wp_register_script( 'mudcm-frontend', MUDCM_URL . 'assets/js/mudcm-frontend.js', array(), MUDCM_VERSION, true );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {
		wp_enqueue_style( 'mudcm-admin', MUDCM_URL . 'assets/css/mudcm-admin.css', array(), MUDCM_VERSION );
	}

	/**
	 * Register shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcodes() {
		add_shortcode( 'mud_login', array( $this, 'shortcode_login' ) );
		add_shortcode( 'mud_register', array( $this, 'shortcode_register' ) );
		add_shortcode( 'mud_dashboard', array( $this, 'shortcode_dashboard' ) );
		add_shortcode( 'mud_case_form', array( $this, 'shortcode_case_form' ) );
		add_shortcode( 'mud_my_cases', array( $this, 'shortcode_my_cases' ) );
		add_shortcode( 'mud_case_view', array( $this, 'shortcode_case_view' ) );
	}

	/**
	 * Handle login/register forms.
	 *
	 * @return void
	 */
	public function handle_auth_forms() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		if ( isset( $_POST['mudcm_register_nonce'] ) ) {
			$this->process_registration();
		}

		if ( isset( $_POST['mudcm_login_nonce'] ) ) {
			$this->process_login();
		}
	}

	/**
	 * Handle dashboard and case form submissions.
	 *
	 * @return void
	 */
	public function handle_frontend_post_actions() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['mudcm_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['mudcm_action'] ) );
		if ( 'save_profile' === $action ) {
			$this->process_profile_update();
		}

		if ( 'submit_case' === $action ) {
			$this->process_case_submission();
		}
	}

	/**
	 * Generate plugin page url by option key.
	 *
	 * @param string $option_key Option key.
	 * @param string $fallback_path Fallback path.
	 *
	 * @return string
	 */
	private function get_page_url( $option_key, $fallback_path ) {
		$page_id = (int) get_option( $option_key, 0 );
		if ( $page_id ) {
			$url = get_permalink( $page_id );
			if ( $url ) {
				return $url;
			}
		}

		return home_url( '/' . ltrim( $fallback_path, '/' ) . '/' );
	}

	/**
	 * Login shortcode.
	 *
	 * @return string
	 */
	public function shortcode_login() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( is_user_logged_in() ) {
			$dashboard_url = $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' );
			return '<div class="mudcm-auth-card"><p>' . esc_html__( 'You are already logged in.', 'medical-user-dashboard-case-manager' ) . '</p><a class="mudcm-btn" href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Go to Dashboard', 'medical-user-dashboard-case-manager' ) . '</a></div>';
		}

		ob_start();
		?>
		<div class="mudcm-auth-card">
			<h3><?php esc_html_e( 'Login', 'medical-user-dashboard-case-manager' ); ?></h3>
			<?php $this->render_flash_messages(); ?>
			<form method="post" class="mudcm-form" action="">
				<?php wp_nonce_field( 'mudcm_login_action', 'mudcm_login_nonce' ); ?>
				<p>
					<label for="mudcm_login_email"><?php esc_html_e( 'Email', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="email" id="mudcm_login_email" name="mudcm_login_email" required>
				</p>
				<p>
					<label for="mudcm_login_password"><?php esc_html_e( 'Password', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="password" id="mudcm_login_password" name="mudcm_login_password" required>
				</p>
				<button type="submit" class="mudcm-btn"><?php esc_html_e( 'Login', 'medical-user-dashboard-case-manager' ); ?></button>
			</form>
			<p class="mudcm-muted"><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lost your password?', 'medical-user-dashboard-case-manager' ); ?></a></p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Register shortcode.
	 *
	 * @return string
	 */
	public function shortcode_register() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( is_user_logged_in() ) {
			$dashboard_url = $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' );
			return '<div class="mudcm-auth-card"><p>' . esc_html__( 'You are already registered and logged in.', 'medical-user-dashboard-case-manager' ) . '</p><a class="mudcm-btn" href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Go to Dashboard', 'medical-user-dashboard-case-manager' ) . '</a></div>';
		}

		ob_start();
		?>
		<div class="mudcm-auth-card">
			<h3><?php esc_html_e( 'Register', 'medical-user-dashboard-case-manager' ); ?></h3>
			<?php $this->render_flash_messages(); ?>
			<form method="post" class="mudcm-form" action="">
				<?php wp_nonce_field( 'mudcm_register_action', 'mudcm_register_nonce' ); ?>
				<p>
					<label for="mudcm_register_name"><?php esc_html_e( 'Full Name', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="text" id="mudcm_register_name" name="mudcm_register_name" required>
				</p>
				<p>
					<label for="mudcm_register_email"><?php esc_html_e( 'Email', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="email" id="mudcm_register_email" name="mudcm_register_email" required>
				</p>
				<p>
					<label for="mudcm_register_password"><?php esc_html_e( 'Password', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="password" id="mudcm_register_password" name="mudcm_register_password" minlength="8" required>
				</p>
				<p>
					<label for="mudcm_register_password_confirm"><?php esc_html_e( 'Confirm Password', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="password" id="mudcm_register_password_confirm" name="mudcm_register_password_confirm" minlength="8" required>
				</p>
				<button type="submit" class="mudcm-btn"><?php esc_html_e( 'Create Account', 'medical-user-dashboard-case-manager' ); ?></button>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Dashboard shortcode.
	 *
	 * @return string
	 */
	public function shortcode_dashboard() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( ! is_user_logged_in() ) {
			$login_url    = $this->get_page_url( 'mud_login_page', 'login' );
			$register_url = $this->get_page_url( 'mud_register_page', 'register' );
			ob_start();
			?>
			<div class="mudcm-auth-card">
				<p><?php esc_html_e( 'Please login or register to access your dashboard.', 'medical-user-dashboard-case-manager' ); ?></p>
				<p>
					<a class="mudcm-btn" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Login', 'medical-user-dashboard-case-manager' ); ?></a>
					<a class="mudcm-btn mudcm-btn-secondary" href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Register', 'medical-user-dashboard-case-manager' ); ?></a>
				</p>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$user_id = get_current_user_id();
		$user    = wp_get_current_user();

		$profile_phone   = (string) get_user_meta( $user_id, 'mudcm_phone', true );
		$profile_country = (string) get_user_meta( $user_id, 'mudcm_country', true );
		$today           = wp_date( get_option( 'date_format' ) );
		$case_form_url   = $this->get_page_url( 'mud_case_form_page', 'submit-case' );
		$cases_url       = $this->get_page_url( 'mud_my_cases_page', 'my-cases' );
		$logout_url      = wp_logout_url( $this->get_page_url( 'mud_login_page', 'login' ) );

		$stats = $this->get_user_case_stats( $user_id );

		ob_start();
		?>
		<div class="mudcm-wrapper">
			<aside class="mudcm-sidebar">
				<div class="mudcm-brand"><?php esc_html_e( 'Medical Portal', 'medical-user-dashboard-case-manager' ); ?></div>
				<nav>
					<a href="#mudcm-overview"><?php esc_html_e( 'Overview', 'medical-user-dashboard-case-manager' ); ?></a>
					<a href="#mudcm-cases"><?php esc_html_e( 'My Cases', 'medical-user-dashboard-case-manager' ); ?></a>
					<a href="#mudcm-profile"><?php esc_html_e( 'Profile Settings', 'medical-user-dashboard-case-manager' ); ?></a>
					<a href="<?php echo esc_url( $logout_url ); ?>"><?php esc_html_e( 'Logout', 'medical-user-dashboard-case-manager' ); ?></a>
				</nav>
			</aside>
			<section class="mudcm-content">
				<?php $this->render_flash_messages(); ?>
				<div id="mudcm-overview" class="mudcm-card mudcm-welcome-card">
					<h3><?php echo esc_html( sprintf( __( 'Welcome, %s', 'medical-user-dashboard-case-manager' ), $user->display_name ) ); ?></h3>
					<p><?php echo esc_html( $today ); ?></p>
				</div>

				<div class="mudcm-card">
					<h4><?php esc_html_e( 'Case Submission', 'medical-user-dashboard-case-manager' ); ?></h4>
					<p><?php esc_html_e( 'Start a new case or review your submitted medical cases.', 'medical-user-dashboard-case-manager' ); ?></p>
					<div class="mudcm-actions">
						<a class="mudcm-btn" href="<?php echo esc_url( $case_form_url ); ?>"><?php esc_html_e( 'Start Case Submission', 'medical-user-dashboard-case-manager' ); ?></a>
						<a class="mudcm-btn mudcm-btn-secondary" href="<?php echo esc_url( $cases_url ); ?>"><?php esc_html_e( 'View Submitted Cases', 'medical-user-dashboard-case-manager' ); ?></a>
					</div>
				</div>

				<div class="mudcm-stats">
					<div class="mudcm-card"><strong><?php echo esc_html( (string) $stats['quote_pending'] ); ?></strong><span><?php esc_html_e( 'Pending Quotes', 'medical-user-dashboard-case-manager' ); ?></span></div>
					<div class="mudcm-card"><strong><?php echo esc_html( (string) $stats['consultation_scheduled'] ); ?></strong><span><?php esc_html_e( 'Upcoming Consultations', 'medical-user-dashboard-case-manager' ); ?></span></div>
					<div class="mudcm-card"><strong><?php echo esc_html( (string) $stats['active_journey'] ); ?></strong><span><?php esc_html_e( 'Active Journey', 'medical-user-dashboard-case-manager' ); ?></span></div>
				</div>

				<div id="mudcm-cases" class="mudcm-card">
					<h4><?php esc_html_e( 'My Medical Cases', 'medical-user-dashboard-case-manager' ); ?></h4>
					<?php $this->render_case_list_table( $user_id, 5 ); ?>
				</div>

				<div id="mudcm-profile" class="mudcm-card">
					<h4><?php esc_html_e( 'Profile Settings', 'medical-user-dashboard-case-manager' ); ?></h4>
					<form method="post" class="mudcm-form" action="">
						<?php wp_nonce_field( 'mudcm_save_profile', 'mudcm_profile_nonce' ); ?>
						<input type="hidden" name="mudcm_action" value="save_profile">
						<p>
							<label for="mudcm_display_name"><?php esc_html_e( 'Display Name', 'medical-user-dashboard-case-manager' ); ?></label>
							<input type="text" id="mudcm_display_name" name="mudcm_display_name" value="<?php echo esc_attr( $user->display_name ); ?>" required>
						</p>
						<p>
							<label for="mudcm_phone"><?php esc_html_e( 'Phone', 'medical-user-dashboard-case-manager' ); ?></label>
							<input type="text" id="mudcm_phone" name="mudcm_phone" value="<?php echo esc_attr( $profile_phone ); ?>">
						</p>
						<p>
							<label for="mudcm_country"><?php esc_html_e( 'Country', 'medical-user-dashboard-case-manager' ); ?></label>
							<input type="text" id="mudcm_country" name="mudcm_country" value="<?php echo esc_attr( $profile_country ); ?>">
						</p>
						<button type="submit" class="mudcm-btn"><?php esc_html_e( 'Save Profile', 'medical-user-dashboard-case-manager' ); ?></button>
					</form>
				</div>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Case form shortcode.
	 *
	 * @return string
	 */
	public function shortcode_case_form() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( ! is_user_logged_in() ) {
			return '<div class="mudcm-auth-card"><p>' . esc_html__( 'Please login first to submit a case.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		$user = wp_get_current_user();
		ob_start();
		?>
		<div class="mudcm-card">
			<h3><?php esc_html_e( 'Submit Medical Case', 'medical-user-dashboard-case-manager' ); ?></h3>
			<?php $this->render_flash_messages(); ?>
			<form method="post" enctype="multipart/form-data" class="mudcm-form" action="">
				<?php wp_nonce_field( 'mudcm_submit_case', 'mudcm_case_nonce' ); ?>
				<input type="hidden" name="mudcm_action" value="submit_case">
				<div class="mudcm-grid-2">
					<p><label><?php esc_html_e( 'Patient Full Name', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="text" name="patient_full_name" required></p>
					<p><label><?php esc_html_e( 'Age', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="number" name="patient_age" min="0" max="120" required></p>
					<p><label><?php esc_html_e( 'Gender', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="text" name="patient_gender" required></p>
					<p><label><?php esc_html_e( 'Phone', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="text" name="patient_phone" required></p>
					<p><label><?php esc_html_e( 'Email', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="email" name="patient_email" value="<?php echo esc_attr( $user->user_email ); ?>" required></p>
					<p><label><?php esc_html_e( 'Country', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="text" name="patient_country" required></p>
				</div>
				<p><label><?php esc_html_e( 'Medical Condition Title', 'medical-user-dashboard-case-manager' ); ?> *</label><input type="text" name="condition_title" required></p>
				<p><label><?php esc_html_e( 'Diagnosis / Condition Details', 'medical-user-dashboard-case-manager' ); ?> *</label><textarea name="diagnosis_details" required></textarea></p>
				<p><label><?php esc_html_e( 'Symptoms', 'medical-user-dashboard-case-manager' ); ?></label><textarea name="symptoms"></textarea></p>
				<p><label><?php esc_html_e( 'Treatment History', 'medical-user-dashboard-case-manager' ); ?></label><textarea name="treatment_history"></textarea></p>
				<p><label><?php esc_html_e( 'Current Medications', 'medical-user-dashboard-case-manager' ); ?></label><textarea name="current_medications"></textarea></p>
				<p><label><?php esc_html_e( 'Preferred Consultation Method', 'medical-user-dashboard-case-manager' ); ?></label><input type="text" name="consultation_method"></p>
				<p><label><?php esc_html_e( 'Additional Notes', 'medical-user-dashboard-case-manager' ); ?></label><textarea name="additional_notes"></textarea></p>
				<p>
					<label><?php esc_html_e( 'Medical Reports / Images / PDFs', 'medical-user-dashboard-case-manager' ); ?></label>
					<input type="file" name="medical_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
					<small><?php esc_html_e( 'Allowed: PDF, JPG, PNG, DOC, DOCX (Max 10MB each).', 'medical-user-dashboard-case-manager' ); ?></small>
				</p>
				<button type="submit" class="mudcm-btn"><?php esc_html_e( 'Submit Case', 'medical-user-dashboard-case-manager' ); ?></button>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * My cases shortcode.
	 *
	 * @return string
	 */
	public function shortcode_my_cases() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( ! is_user_logged_in() ) {
			return '<div class="mudcm-auth-card"><p>' . esc_html__( 'Please login to view your cases.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		ob_start();
		?>
		<div class="mudcm-card">
			<h3><?php esc_html_e( 'My Submitted Cases', 'medical-user-dashboard-case-manager' ); ?></h3>
			<?php $this->render_flash_messages(); ?>
			<?php $this->render_case_list_table( get_current_user_id(), 20 ); ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Case view shortcode.
	 *
	 * @return string
	 */
	public function shortcode_case_view() {
		wp_enqueue_style( 'mudcm-frontend' );
		wp_enqueue_script( 'mudcm-frontend' );

		if ( ! is_user_logged_in() ) {
			return '<div class="mudcm-auth-card"><p>' . esc_html__( 'Please login to view your case.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		$case_id = isset( $_GET['case_id'] ) ? absint( wp_unslash( $_GET['case_id'] ) ) : 0;
		if ( ! $case_id ) {
			return '<div class="mudcm-card"><p>' . esc_html__( 'No case selected.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		$case = get_post( $case_id );
		if ( ! $case || 'medical_case' !== $case->post_type ) {
			return '<div class="mudcm-card"><p>' . esc_html__( 'Invalid case.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		if ( (int) $case->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return '<div class="mudcm-card"><p>' . esc_html__( 'You do not have permission to view this case.', 'medical-user-dashboard-case-manager' ) . '</p></div>';
		}

		$files              = (array) get_post_meta( $case_id, '_mudcm_uploaded_files', true );
		$status_key         = (string) get_post_meta( $case_id, '_mudcm_case_status', true );
		$statuses           = self::case_statuses();
		$status             = isset( $statuses[ $status_key ] ) ? $statuses[ $status_key ] : $statuses['submitted'];
		$admin_notes        = (string) get_post_meta( $case_id, '_mudcm_admin_notes', true );
		$quote_amount       = (string) get_post_meta( $case_id, '_mudcm_quote_amount', true );
		$consultation_dt    = (string) get_post_meta( $case_id, '_mudcm_consultation_datetime', true );
		$consultation_label = $consultation_dt ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $consultation_dt ) ) : '';

		ob_start();
		?>
		<div class="mudcm-card">
			<h3><?php echo esc_html( get_the_title( $case_id ) ); ?></h3>
			<p><span class="mudcm-status mudcm-status-<?php echo esc_attr( sanitize_html_class( $status_key ) ); ?>"><?php echo esc_html( $status ); ?></span></p>
			<h4><?php esc_html_e( 'Case Details', 'medical-user-dashboard-case-manager' ); ?></h4>
			<div class="mudcm-detail-grid">
				<p><strong><?php esc_html_e( 'Patient Name:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_full_name', true ) ); ?></p>
				<p><strong><?php esc_html_e( 'Age:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_age', true ) ); ?></p>
				<p><strong><?php esc_html_e( 'Gender:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_gender', true ) ); ?></p>
				<p><strong><?php esc_html_e( 'Phone:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_phone', true ) ); ?></p>
				<p><strong><?php esc_html_e( 'Email:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_email', true ) ); ?></p>
				<p><strong><?php esc_html_e( 'Country:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_patient_country', true ) ); ?></p>
			</div>
			<p><strong><?php esc_html_e( 'Diagnosis / Condition Details:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo nl2br( esc_html( (string) get_post_meta( $case_id, '_mudcm_diagnosis_details', true ) ) ); ?></p>
			<p><strong><?php esc_html_e( 'Symptoms:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo nl2br( esc_html( (string) get_post_meta( $case_id, '_mudcm_symptoms', true ) ) ); ?></p>
			<p><strong><?php esc_html_e( 'Treatment History:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo nl2br( esc_html( (string) get_post_meta( $case_id, '_mudcm_treatment_history', true ) ) ); ?></p>
			<p><strong><?php esc_html_e( 'Current Medications:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo nl2br( esc_html( (string) get_post_meta( $case_id, '_mudcm_current_medications', true ) ) ); ?></p>
			<p><strong><?php esc_html_e( 'Preferred Consultation Method:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo esc_html( (string) get_post_meta( $case_id, '_mudcm_consultation_method', true ) ); ?></p>
			<p><strong><?php esc_html_e( 'Additional Notes:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo nl2br( esc_html( (string) get_post_meta( $case_id, '_mudcm_additional_notes', true ) ) ); ?></p>

			<h4><?php esc_html_e( 'Uploaded Files', 'medical-user-dashboard-case-manager' ); ?></h4>
			<?php if ( ! empty( $files ) ) : ?>
				<ul>
					<?php foreach ( $files as $file ) : ?>
						<?php if ( ! empty( $file['url'] ) ) : ?>
							<li><a href="<?php echo esc_url( $file['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( basename( (string) $file['url'] ) ); ?></a></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'No files uploaded.', 'medical-user-dashboard-case-manager' ); ?></p>
			<?php endif; ?>

			<h4><?php esc_html_e( 'Admin Updates', 'medical-user-dashboard-case-manager' ); ?></h4>
			<p><strong><?php esc_html_e( 'Admin Notes:', 'medical-user-dashboard-case-manager' ); ?></strong><br><?php echo $admin_notes ? nl2br( esc_html( $admin_notes ) ) : esc_html__( 'No notes yet.', 'medical-user-dashboard-case-manager' ); ?></p>
			<p><strong><?php esc_html_e( 'Quote Amount:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo $quote_amount ? esc_html( $quote_amount ) : esc_html__( 'Not provided', 'medical-user-dashboard-case-manager' ); ?></p>
			<p><strong><?php esc_html_e( 'Consultation Date/Time:', 'medical-user-dashboard-case-manager' ); ?></strong> <?php echo $consultation_label ? esc_html( $consultation_label ) : esc_html__( 'Not scheduled', 'medical-user-dashboard-case-manager' ); ?></p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render case list cards.
	 *
	 * @param int $user_id User id.
	 * @param int $limit   Number of cases.
	 *
	 * @return void
	 */
	private function render_case_list_table( $user_id, $limit ) {
		$cases = get_posts(
			array(
				'post_type'      => 'medical_case',
				'post_status'    => 'publish',
				'author'         => $user_id,
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$case_view_url = $this->get_page_url( 'mud_case_view_page', 'case-details' );
		$statuses      = self::case_statuses();

		if ( empty( $cases ) ) {
			echo '<p>' . esc_html__( 'No cases found yet.', 'medical-user-dashboard-case-manager' ) . '</p>';
			return;
		}

		echo '<div class="mudcm-case-list">';
		foreach ( $cases as $case ) {
			$status_key = (string) get_post_meta( $case->ID, '_mudcm_case_status', true );
			if ( ! isset( $statuses[ $status_key ] ) ) {
				$status_key = 'submitted';
			}
			$case_url = add_query_arg( array( 'case_id' => $case->ID ), $case_view_url );
			echo '<article class="mudcm-case-item">';
			echo '<h5>' . esc_html( get_the_title( $case->ID ) ) . '</h5>';
			echo '<p>' . esc_html( get_the_date( get_option( 'date_format' ), $case->ID ) ) . '</p>';
			echo '<span class="mudcm-status mudcm-status-' . esc_attr( sanitize_html_class( $status_key ) ) . '">' . esc_html( $statuses[ $status_key ] ) . '</span>';
			echo '<a class="mudcm-btn mudcm-btn-sm" href="' . esc_url( $case_url ) . '">' . esc_html__( 'View', 'medical-user-dashboard-case-manager' ) . '</a>';
			echo '</article>';
		}
		echo '</div>';
	}

	/**
	 * Process registration submission.
	 *
	 * @return void
	 */
	private function process_registration() {
		if ( ! isset( $_POST['mudcm_register_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mudcm_register_nonce'] ) ), 'mudcm_register_action' ) ) {
			$this->set_flash_message( 'error', __( 'Invalid registration request.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$full_name        = isset( $_POST['mudcm_register_name'] ) ? sanitize_text_field( wp_unslash( $_POST['mudcm_register_name'] ) ) : '';
		$email            = isset( $_POST['mudcm_register_email'] ) ? sanitize_email( wp_unslash( $_POST['mudcm_register_email'] ) ) : '';
		$password         = isset( $_POST['mudcm_register_password'] ) ? (string) wp_unslash( $_POST['mudcm_register_password'] ) : '';
		$password_confirm = isset( $_POST['mudcm_register_password_confirm'] ) ? (string) wp_unslash( $_POST['mudcm_register_password_confirm'] ) : '';

		if ( empty( $full_name ) || ! is_email( $email ) || empty( $password ) ) {
			$this->set_flash_message( 'error', __( 'Please fill all required registration fields.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		if ( $password !== $password_confirm ) {
			$this->set_flash_message( 'error', __( 'Passwords do not match.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		if ( email_exists( $email ) ) {
			$this->set_flash_message( 'error', __( 'This email is already registered.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$user_id = wp_create_user( $email, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			$this->set_flash_message( 'error', __( 'Unable to register. Please try again.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $full_name,
				'nickname'     => $full_name,
			)
		);

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id );
		$this->set_flash_message( 'success', __( 'Registration successful. Welcome!', 'medical-user-dashboard-case-manager' ) );

		wp_safe_redirect( $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' ) );
		exit;
	}

	/**
	 * Process login submission.
	 *
	 * @return void
	 */
	private function process_login() {
		if ( ! isset( $_POST['mudcm_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mudcm_login_nonce'] ) ), 'mudcm_login_action' ) ) {
			$this->set_flash_message( 'error', __( 'Invalid login request.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$email    = isset( $_POST['mudcm_login_email'] ) ? sanitize_email( wp_unslash( $_POST['mudcm_login_email'] ) ) : '';
		$password = isset( $_POST['mudcm_login_password'] ) ? (string) wp_unslash( $_POST['mudcm_login_password'] ) : '';

		if ( ! is_email( $email ) || empty( $password ) ) {
			$this->set_flash_message( 'error', __( 'Please enter a valid email and password.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$user = wp_signon(
			array(
				'user_login'    => $email,
				'user_password' => $password,
				'remember'      => true,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			$this->set_flash_message( 'error', __( 'Invalid login credentials.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$this->set_flash_message( 'success', __( 'Login successful.', 'medical-user-dashboard-case-manager' ) );
		wp_safe_redirect( $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' ) );
		exit;
	}

	/**
	 * Process profile update.
	 *
	 * @return void
	 */
	private function process_profile_update() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! isset( $_POST['mudcm_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mudcm_profile_nonce'] ) ), 'mudcm_save_profile' ) ) {
			$this->set_flash_message( 'error', __( 'Security check failed for profile update.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$user_id      = get_current_user_id();
		$display_name = isset( $_POST['mudcm_display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['mudcm_display_name'] ) ) : '';
		$phone        = isset( $_POST['mudcm_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['mudcm_phone'] ) ) : '';
		$country      = isset( $_POST['mudcm_country'] ) ? sanitize_text_field( wp_unslash( $_POST['mudcm_country'] ) ) : '';

		if ( empty( $display_name ) ) {
			$this->set_flash_message( 'error', __( 'Display name is required.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $display_name,
			)
		);

		update_user_meta( $user_id, 'mudcm_phone', $phone );
		update_user_meta( $user_id, 'mudcm_country', $country );

		$this->set_flash_message( 'success', __( 'Profile updated successfully.', 'medical-user-dashboard-case-manager' ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' ) );
		exit;
	}

	/**
	 * Process case submission.
	 *
	 * @return void
	 */
	private function process_case_submission() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! isset( $_POST['mudcm_case_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mudcm_case_nonce'] ) ), 'mudcm_submit_case' ) ) {
			$this->set_flash_message( 'error', __( 'Invalid case submission request.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$fields = array(
			'patient_full_name'   => isset( $_POST['patient_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['patient_full_name'] ) ) : '',
			'patient_age'         => isset( $_POST['patient_age'] ) ? absint( wp_unslash( $_POST['patient_age'] ) ) : 0,
			'patient_gender'      => isset( $_POST['patient_gender'] ) ? sanitize_text_field( wp_unslash( $_POST['patient_gender'] ) ) : '',
			'patient_phone'       => isset( $_POST['patient_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['patient_phone'] ) ) : '',
			'patient_email'       => isset( $_POST['patient_email'] ) ? sanitize_email( wp_unslash( $_POST['patient_email'] ) ) : '',
			'patient_country'     => isset( $_POST['patient_country'] ) ? sanitize_text_field( wp_unslash( $_POST['patient_country'] ) ) : '',
			'condition_title'     => isset( $_POST['condition_title'] ) ? sanitize_text_field( wp_unslash( $_POST['condition_title'] ) ) : '',
			'diagnosis_details'   => isset( $_POST['diagnosis_details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['diagnosis_details'] ) ) : '',
			'symptoms'            => isset( $_POST['symptoms'] ) ? sanitize_textarea_field( wp_unslash( $_POST['symptoms'] ) ) : '',
			'treatment_history'   => isset( $_POST['treatment_history'] ) ? sanitize_textarea_field( wp_unslash( $_POST['treatment_history'] ) ) : '',
			'current_medications' => isset( $_POST['current_medications'] ) ? sanitize_textarea_field( wp_unslash( $_POST['current_medications'] ) ) : '',
			'consultation_method' => isset( $_POST['consultation_method'] ) ? sanitize_text_field( wp_unslash( $_POST['consultation_method'] ) ) : '',
			'additional_notes'    => isset( $_POST['additional_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['additional_notes'] ) ) : '',
		);

		if ( empty( $fields['patient_full_name'] ) || empty( $fields['patient_age'] ) || empty( $fields['patient_gender'] ) || empty( $fields['patient_phone'] ) || empty( $fields['patient_email'] ) || empty( $fields['patient_country'] ) || empty( $fields['condition_title'] ) || empty( $fields['diagnosis_details'] ) ) {
			$this->set_flash_message( 'error', __( 'Please complete all required fields in the case form.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		if ( ! is_email( $fields['patient_email'] ) ) {
			$this->set_flash_message( 'error', __( 'Please provide a valid patient email address.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		$case_id = wp_insert_post(
			array(
				'post_type'    => 'medical_case',
				'post_status'  => 'publish',
				'post_title'   => $fields['condition_title'],
				'post_content' => $fields['diagnosis_details'],
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $case_id ) ) {
			$this->set_flash_message( 'error', __( 'Unable to save your case.', 'medical-user-dashboard-case-manager' ) );
			return;
		}

		update_post_meta( $case_id, '_mudcm_case_status', 'submitted' );
		foreach ( $fields as $key => $value ) {
			update_post_meta( $case_id, '_mudcm_' . $key, $value );
		}

		$uploads = $this->handle_case_uploads( 'medical_files', $case_id );
		update_post_meta( $case_id, '_mudcm_uploaded_files', $uploads );

		$this->send_case_submission_emails( $case_id );

		$this->set_flash_message( 'success', __( 'Case submitted successfully.', 'medical-user-dashboard-case-manager' ) );
		wp_safe_redirect( add_query_arg( 'mudcm_notice', 'case_submitted', $this->get_page_url( 'mud_dashboard_page', 'user-dashboard' ) ) );
		exit;
	}

	/**
	 * Handle file uploads for case.
	 *
	 * @param string $field_name Input field name.
	 * @param int    $case_id Case post id.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function handle_case_uploads( $field_name, $case_id ) {
		$uploaded = array();

		if ( empty( $_FILES[ $field_name ] ) || empty( $_FILES[ $field_name ]['name'] ) ) {
			return $uploaded;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$files = $_FILES[ $field_name ];
		$count = count( (array) $files['name'] );

		for ( $i = 0; $i < $count; $i++ ) {
			if ( empty( $files['name'][ $i ] ) ) {
				continue;
			}

			if ( (int) $files['size'][ $i ] > 10 * 1024 * 1024 ) {
				continue;
			}

			$file_array = array(
				'name'     => sanitize_file_name( wp_unslash( $files['name'][ $i ] ) ),
				'type'     => sanitize_text_field( wp_unslash( $files['type'][ $i ] ) ),
				'tmp_name' => sanitize_text_field( wp_unslash( $files['tmp_name'][ $i ] ) ),
				'error'    => (int) $files['error'][ $i ],
				'size'     => (int) $files['size'][ $i ],
			);

			$check = wp_check_filetype_and_ext( $file_array['tmp_name'], $file_array['name'], $this->allowed_mimes );
			if ( empty( $check['type'] ) || ! in_array( $check['type'], $this->allowed_mimes, true ) ) {
				continue;
			}

			$overrides = array(
				'test_form' => false,
				'mimes'     => $this->allowed_mimes,
			);

			$attachment_id = media_handle_sideload( $file_array, $case_id, null, $overrides );
			if ( is_wp_error( $attachment_id ) ) {
				continue;
			}

			$uploaded[] = array(
				'attachment_id' => (int) $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
			);
		}

		return $uploaded;
	}

	/**
	 * Set flash message.
	 *
	 * @param string $type    Message type.
	 * @param string $message Message string.
	 *
	 * @return void
	 */
	private function set_flash_message( $type, $message ) {
		if ( ! session_id() ) {
			session_start();
		}
		$_SESSION['mudcm_flash'] = array(
			'type'    => sanitize_key( $type ),
			'message' => sanitize_text_field( $message ),
		);
	}

	/**
	 * Render flash message.
	 *
	 * @return void
	 */
	private function render_flash_messages() {
		if ( ! session_id() ) {
			session_start();
		}

		if ( empty( $_SESSION['mudcm_flash'] ) ) {
			return;
		}

		$flash = $_SESSION['mudcm_flash'];
		unset( $_SESSION['mudcm_flash'] );
		echo '<div class="mudcm-alert mudcm-alert-' . esc_attr( $flash['type'] ) . '">' . esc_html( $flash['message'] ) . '</div>';
	}

	/**
	 * Register meta boxes.
	 *
	 * @return void
	 */
	public function register_meta_boxes() {
		add_meta_box( 'mudcm_patient_details', __( 'Patient Details', 'medical-user-dashboard-case-manager' ), array( $this, 'render_patient_meta_box' ), 'medical_case', 'normal', 'default' );
		add_meta_box( 'mudcm_medical_details', __( 'Medical Details', 'medical-user-dashboard-case-manager' ), array( $this, 'render_medical_meta_box' ), 'medical_case', 'normal', 'default' );
		add_meta_box( 'mudcm_files', __( 'Uploaded Files', 'medical-user-dashboard-case-manager' ), array( $this, 'render_files_meta_box' ), 'medical_case', 'side', 'default' );
		add_meta_box( 'mudcm_case_updates', __( 'Case Status & Admin Updates', 'medical-user-dashboard-case-manager' ), array( $this, 'render_updates_meta_box' ), 'medical_case', 'side', 'default' );
	}

	/**
	 * Render patient details meta.
	 *
	 * @param WP_Post $post Post object.
	 *
	 * @return void
	 */
	public function render_patient_meta_box( $post ) {
		wp_nonce_field( 'mudcm_admin_save_case', 'mudcm_admin_case_nonce' );
		$fields = array(
			'patient_full_name' => 'Patient Full Name',
			'patient_age'       => 'Age',
			'patient_gender'    => 'Gender',
			'patient_phone'     => 'Phone',
			'patient_email'     => 'Email',
			'patient_country'   => 'Country',
		);
		foreach ( $fields as $key => $label ) {
			$value = (string) get_post_meta( $post->ID, '_mudcm_' . $key, true );
			echo '<p><label><strong>' . esc_html( $label ) . '</strong></label><br><input type="text" class="widefat" name="mudcm_meta[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></p>';
		}
	}

	/**
	 * Render medical details meta.
	 *
	 * @param WP_Post $post Post object.
	 *
	 * @return void
	 */
	public function render_medical_meta_box( $post ) {
		$fields = array(
			'diagnosis_details'   => 'Diagnosis / Condition Details',
			'symptoms'            => 'Symptoms',
			'treatment_history'   => 'Treatment History',
			'current_medications' => 'Current Medications',
			'consultation_method' => 'Preferred Consultation Method',
			'additional_notes'    => 'Additional Notes',
		);
		foreach ( $fields as $key => $label ) {
			$value = (string) get_post_meta( $post->ID, '_mudcm_' . $key, true );
			echo '<p><label><strong>' . esc_html( $label ) . '</strong></label><br><textarea class="widefat" rows="3" name="mudcm_meta[' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea></p>';
		}
	}

	/**
	 * Render files meta box.
	 *
	 * @param WP_Post $post Post object.
	 *
	 * @return void
	 */
	public function render_files_meta_box( $post ) {
		$files = (array) get_post_meta( $post->ID, '_mudcm_uploaded_files', true );
		if ( empty( $files ) ) {
			echo '<p>' . esc_html__( 'No files uploaded.', 'medical-user-dashboard-case-manager' ) . '</p>';
			return;
		}

		echo '<ul>';
		foreach ( $files as $file ) {
			if ( ! empty( $file['url'] ) ) {
				echo '<li><a target="_blank" rel="noopener noreferrer" href="' . esc_url( $file['url'] ) . '">' . esc_html( basename( (string) $file['url'] ) ) . '</a></li>';
			}
		}
		echo '</ul>';
	}

	/**
	 * Render admin updates meta.
	 *
	 * @param WP_Post $post Post object.
	 *
	 * @return void
	 */
	public function render_updates_meta_box( $post ) {
		$statuses            = self::case_statuses();
		$current_status      = (string) get_post_meta( $post->ID, '_mudcm_case_status', true );
		$admin_notes         = (string) get_post_meta( $post->ID, '_mudcm_admin_notes', true );
		$quote_amount        = (string) get_post_meta( $post->ID, '_mudcm_quote_amount', true );
		$consultation_dt     = (string) get_post_meta( $post->ID, '_mudcm_consultation_datetime', true );
		$consultation_dt_val = $consultation_dt ? gmdate( 'Y-m-d\TH:i', strtotime( $consultation_dt ) ) : '';
		?>
		<p>
			<label><strong><?php esc_html_e( 'Case Status', 'medical-user-dashboard-case-manager' ); ?></strong></label><br>
			<select name="mudcm_meta[case_status]" class="widefat">
				<?php foreach ( $statuses as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current_status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label><strong><?php esc_html_e( 'Admin Notes', 'medical-user-dashboard-case-manager' ); ?></strong></label><br>
			<textarea class="widefat" rows="5" name="mudcm_meta[admin_notes]"><?php echo esc_textarea( $admin_notes ); ?></textarea>
		</p>
		<p>
			<label><strong><?php esc_html_e( 'Quote Amount', 'medical-user-dashboard-case-manager' ); ?></strong></label><br>
			<input type="text" class="widefat" name="mudcm_meta[quote_amount]" value="<?php echo esc_attr( $quote_amount ); ?>">
		</p>
		<p>
			<label><strong><?php esc_html_e( 'Consultation Date/Time', 'medical-user-dashboard-case-manager' ); ?></strong></label><br>
			<input type="datetime-local" class="widefat" name="mudcm_meta[consultation_datetime]" value="<?php echo esc_attr( $consultation_dt_val ); ?>">
		</p>
		<?php
	}

	/**
	 * Save case meta boxes.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post Post object.
	 * @param bool    $update Is update.
	 *
	 * @return void
	 */
	public function save_case_meta_boxes( $post_id, $post, $update ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['mudcm_admin_case_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mudcm_admin_case_nonce'] ) ), 'mudcm_admin_save_case' ) ) {
			return;
		}

		if ( empty( $_POST['mudcm_meta'] ) || ! is_array( $_POST['mudcm_meta'] ) ) {
			return;
		}

		$meta = wp_unslash( $_POST['mudcm_meta'] );
		$simple_fields = array(
			'patient_full_name',
			'patient_age',
			'patient_gender',
			'patient_phone',
			'patient_email',
			'patient_country',
			'diagnosis_details',
			'symptoms',
			'treatment_history',
			'current_medications',
			'consultation_method',
			'additional_notes',
			'admin_notes',
			'quote_amount',
		);

		foreach ( $simple_fields as $field_key ) {
			if ( isset( $meta[ $field_key ] ) ) {
				$value = in_array( $field_key, array( 'diagnosis_details', 'symptoms', 'treatment_history', 'current_medications', 'additional_notes', 'admin_notes' ), true ) ? sanitize_textarea_field( $meta[ $field_key ] ) : sanitize_text_field( $meta[ $field_key ] );
				update_post_meta( $post_id, '_mudcm_' . $field_key, $value );
			}
		}

		if ( isset( $meta['case_status'] ) ) {
			$status_key = sanitize_key( $meta['case_status'] );
			if ( array_key_exists( $status_key, self::case_statuses() ) ) {
				update_post_meta( $post_id, '_mudcm_case_status', $status_key );
			}
		}

		if ( isset( $meta['consultation_datetime'] ) ) {
			$raw = sanitize_text_field( $meta['consultation_datetime'] );
			if ( ! empty( $raw ) ) {
				$date_time = gmdate( 'Y-m-d H:i:s', strtotime( $raw ) );
				update_post_meta( $post_id, '_mudcm_consultation_datetime', $date_time );
			} else {
				delete_post_meta( $post_id, '_mudcm_consultation_datetime' );
			}
		}
	}

	/**
	 * Add admin columns.
	 *
	 * @param array<string,string> $columns Existing columns.
	 *
	 * @return array<string,string>
	 */
	public function add_case_columns( $columns ) {
		$new_columns              = array();
		$new_columns['cb']        = $columns['cb'];
		$new_columns['title']     = __( 'Case Title', 'medical-user-dashboard-case-manager' );
		$new_columns['patient']   = __( 'Patient Name', 'medical-user-dashboard-case-manager' );
		$new_columns['user']      = __( 'User', 'medical-user-dashboard-case-manager' );
		$new_columns['status']    = __( 'Status', 'medical-user-dashboard-case-manager' );
		$new_columns['date']      = __( 'Date Submitted', 'medical-user-dashboard-case-manager' );
		return $new_columns;
	}

	/**
	 * Render custom admin columns.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Post id.
	 *
	 * @return void
	 */
	public function render_case_columns( $column, $post_id ) {
		if ( 'patient' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_mudcm_patient_full_name', true ) );
		}

		if ( 'user' === $column ) {
			$author = get_user_by( 'id', (int) get_post_field( 'post_author', $post_id ) );
			echo $author ? esc_html( $author->user_email ) : esc_html__( 'Unknown', 'medical-user-dashboard-case-manager' );
		}

		if ( 'status' === $column ) {
			$status_key = (string) get_post_meta( $post_id, '_mudcm_case_status', true );
			$statuses   = self::case_statuses();
			echo isset( $statuses[ $status_key ] ) ? esc_html( $statuses[ $status_key ] ) : esc_html( $statuses['submitted'] );
		}
	}

	/**
	 * Get user case stats for dashboard.
	 *
	 * @param int $user_id User id.
	 *
	 * @return array<string,int>
	 */
	private function get_user_case_stats( $user_id ) {
		$case_ids = get_posts(
			array(
				'post_type'      => 'medical_case',
				'post_status'    => 'publish',
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$stats = array(
			'quote_pending'          => 0,
			'consultation_scheduled' => 0,
			'active_journey'         => 0,
		);

		foreach ( $case_ids as $case_id ) {
			$status = (string) get_post_meta( $case_id, '_mudcm_case_status', true );
			if ( 'quote_pending' === $status ) {
				$stats['quote_pending']++;
			}
			if ( 'consultation_scheduled' === $status ) {
				$stats['consultation_scheduled']++;
			}
			if ( in_array( $status, array( 'submitted', 'under_review', 'quote_pending', 'quote_provided', 'consultation_scheduled' ), true ) ) {
				$stats['active_journey']++;
			}
		}

		return $stats;
	}

	/**
	 * Send emails after new submission.
	 *
	 * @param int $case_id Case id.
	 *
	 * @return void
	 */
	private function send_case_submission_emails( $case_id ) {
		$case        = get_post( $case_id );
		$patient     = (string) get_post_meta( $case_id, '_mudcm_patient_full_name', true );
		$patient_mail = (string) get_post_meta( $case_id, '_mudcm_patient_email', true );
		$admin_email = get_option( 'admin_email' );

		$admin_subject = sprintf( __( 'New Medical Case Submitted: %s', 'medical-user-dashboard-case-manager' ), $case->post_title );
		$admin_message = sprintf(
			/* translators: 1: case title, 2: patient name, 3: case id */
			__( "A new medical case was submitted.\n\nCase: %1$s\nPatient: %2$s\nCase ID: %3$d", 'medical-user-dashboard-case-manager' ),
			$case->post_title,
			$patient,
			$case_id
		);
		wp_mail( $admin_email, $admin_subject, $admin_message );

		if ( is_email( $patient_mail ) ) {
			$user_subject = __( 'Your medical case was submitted', 'medical-user-dashboard-case-manager' );
			$user_message = sprintf(
				/* translators: 1: patient name, 2: case title */
				__( "Hello %1$s,\n\nYour case \"%2$s\" has been submitted successfully. We will review it soon.", 'medical-user-dashboard-case-manager' ),
				$patient,
				$case->post_title
			);
			wp_mail( $patient_mail, $user_subject, $user_message );
		}
	}

	/**
	 * Send status update email.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post Post object.
	 *
	 * @return void
	 */
	public function notify_user_on_status_update( $new_status, $old_status, $post ) {
		if ( 'medical_case' !== $post->post_type || 'publish' !== $new_status ) {
			return;
		}

		if ( 'auto-draft' === $old_status ) {
			return;
		}

		$current_status = (string) get_post_meta( $post->ID, '_mudcm_case_status', true );
		$previous       = (string) get_post_meta( $post->ID, '_mudcm_case_status_last_notified', true );

		if ( $current_status === $previous ) {
			return;
		}

		$statuses = self::case_statuses();
		if ( ! isset( $statuses[ $current_status ] ) ) {
			return;
		}

		$email = (string) get_post_meta( $post->ID, '_mudcm_patient_email', true );
		if ( ! is_email( $email ) ) {
			return;
		}

		$subject = sprintf( __( 'Case Status Updated: %s', 'medical-user-dashboard-case-manager' ), $post->post_title );
		$message = sprintf(
			/* translators: 1: case title, 2: status label */
			__( "Your case \"%1$s\" status has been updated to: %2$s", 'medical-user-dashboard-case-manager' ),
			$post->post_title,
			$statuses[ $current_status ]
		);
		wp_mail( $email, $subject, $message );
		update_post_meta( $post->ID, '_mudcm_case_status_last_notified', $current_status );
	}
}
