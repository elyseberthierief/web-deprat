<?php
/**
 * Interface d'administration DEPRAT, exclusivement pour les administrateurs.
 * Les pages réelles du wp-admin ne sont ni déplacées ni désenregistrées :
 * la navigation alternative est fabriquée à partir de leurs liens existants.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function deprat_admin_design_enabled() {
    return is_admin() && current_user_can( 'manage_options' )
        && 'classic' !== get_user_meta( get_current_user_id(), 'deprat_admin_menu_mode', true );
}

function deprat_admin_menu_mode_url( $mode ) {
    return wp_nonce_url(
        add_query_arg( array(
            'action' => 'deprat_admin_menu_mode',
            'mode' => $mode,
        ), admin_url( 'admin-post.php' ) ),
        'deprat_admin_menu_mode_' . $mode
    );
}

add_action( 'admin_post_deprat_admin_menu_mode', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès réservé à l’administration.' ); }
    $mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';
    if ( ! in_array( $mode, array( 'classic', 'deprat' ), true ) ) { wp_die( 'Mode invalide.' ); }
    check_admin_referer( 'deprat_admin_menu_mode_' . $mode );
    update_user_meta( get_current_user_id(), 'deprat_admin_menu_mode', $mode );
    $referer = wp_get_referer();
    $destination = $referer && false === strpos( $referer, 'admin-post.php' )
        ? wp_validate_redirect( $referer, admin_url( 'index.php' ) ) : admin_url( 'index.php' );
    wp_safe_redirect( $destination );
    exit;
} );

add_action( 'admin_bar_menu', static function ( $bar ) {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $is_enabled = deprat_admin_design_enabled();
    $bar->add_node( array(
        'id' => 'deprat-admin-mode',
        'parent' => 'top-secondary',
        'title' => $is_enabled ? '↩ Admin classique' : '◆ Admin DEPRAT',
        'href' => deprat_admin_menu_mode_url( $is_enabled ? 'classic' : 'deprat' ),
        'meta' => array( 'title' => $is_enabled ? 'Retrouver le menu WordPress d’origine' : 'Activer le menu DEPRAT' ),
    ) );
}, 999 );

/**
 * Dans l'admin DEPRAT, la liste Clients n'inclut jamais les administrateurs.
 * La vue administrateurs se trouve dans Réglages ADMINISTRATEUR.
 */
function deprat_admin_users_view() {
    return isset( $_GET['deprat_view'] ) && 'admins' === sanitize_key( wp_unslash( $_GET['deprat_view'] ) )
        ? 'admins' : 'clients';
}

add_action( 'pre_get_users', static function ( $query ) {
    if ( ! deprat_admin_design_enabled() || ! current_user_can( 'list_users' )
        || ! function_exists( 'get_current_screen' ) ) { return; }
    $screen = get_current_screen();
    if ( ! $screen || 'users' !== $screen->id ) { return; }
    if ( isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] )
        && ! in_array( sanitize_key( wp_unslash( $_REQUEST['action'] ) ), array( '', '-1' ), true ) ) { return; }
    if ( 'admins' === deprat_admin_users_view() ) {
        $query->set( 'role', 'administrator' );
        $query->set( 'role__in', array() );
        $query->set( 'role__not_in', array() );
        return;
    }
    $role = isset( $_GET['role'] ) && is_scalar( $_GET['role'] )
        ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
    $allowed = array( 'customer', 'deprat_pending' );
    $query->set( 'role', in_array( $role, $allowed, true ) ? $role : '' );
    $query->set( 'role__in', in_array( $role, $allowed, true ) ? array() : $allowed );
    $query->set( 'role__not_in', array( 'administrator' ) );
}, 999 );

add_filter( 'views_users', static function ( $views ) {
    if ( ! deprat_admin_design_enabled() || ! current_user_can( 'list_users' ) ) { return $views; }
    $roles = count_users()['avail_roles'] ?? array();
    $current_role = isset( $_GET['role'] ) && is_scalar( $_GET['role'] )
        ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
    $link = static function ( $label, $url, $count, $active ) {
        return '<a href="' . esc_url( $url ) . '"' . ( $active ? ' class="current" aria-current="page"' : '' ) . '>'
            . esc_html( $label ) . ' <span class="count">(' . esc_html( (string) $count ) . ')</span></a>';
    };
    $clients = admin_url( 'users.php?deprat_view=clients' );
    $admins = admin_url( 'users.php?deprat_view=admins' );
    if ( 'admins' === deprat_admin_users_view() ) {
        return array(
            'administrator' => $link( 'Administrateurs', $admins, (int) ( $roles['administrator'] ?? 0 ), true ),
            'deprat_clients' => '<a href="' . esc_url( $clients ) . '">Retour aux clients professionnels</a>',
        );
    }
    return array(
        'deprat_all_clients' => $link( 'Tous les clients', $clients,
            (int) ( $roles['customer'] ?? 0 ) + (int) ( $roles['deprat_pending'] ?? 0 ),
            ! in_array( $current_role, array( 'customer', 'deprat_pending' ), true ) ),
        'customer' => $link( 'Clients actifs', add_query_arg( 'role', 'customer', $clients ),
            (int) ( $roles['customer'] ?? 0 ), 'customer' === $current_role ),
        'deprat_pending' => $link( 'Comptes pro en attente', add_query_arg( 'role', 'deprat_pending', $clients ),
            (int) ( $roles['deprat_pending'] ?? 0 ), 'deprat_pending' === $current_role ),
    );
} );

/** Ne compter que les demandes exigeant une intervention du service ADV. */
function deprat_admin_adv_action_count() {
    if ( ! function_exists( 'wc_get_orders' ) ) { return 0; }
    $cached = get_transient( 'deprat_admin_adv_action_count_v1' );
    if ( false !== $cached ) { return (int) $cached; }
    // Contrôle réel du méta DEPRAT pour compatibilité HPOS et commandes classiques.
    // Une requête paginée évite de charger tous les dossiers en mémoire.
    $count = 0;
    $page = 1;
    $page_size = 100;
    do {
        $orders = wc_get_orders( array(
            'type' => 'shop_order',
            'status' => array( 'dpr-recu', 'dpr-encours', 'dpr-accepte' ),
            'limit' => $page_size,
            'page' => $page,
            'orderby' => 'ID',
            'order' => 'DESC',
        ) );
        if ( ! is_array( $orders ) ) { break; }
        foreach ( $orders as $order ) {
            if ( $order instanceof WC_Order && 'oui' === $order->get_meta( '_deprat_demande', true ) ) {
                $count++;
            }
        }
        $page++;
    } while ( count( $orders ) === $page_size );
    set_transient( 'deprat_admin_adv_action_count_v1', $count, MINUTE_IN_SECONDS );
    return $count;
}
foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_order_deleted' ) as $deprat_event ) {
    add_action( $deprat_event, static function () { delete_transient( 'deprat_admin_adv_action_count_v1' ); } );
}
unset( $deprat_event );

add_action( 'admin_enqueue_scripts', static function () {
    if ( ! deprat_admin_design_enabled() ) { return; }
    wp_enqueue_style(
        'deprat-admin-navigation',
        plugins_url( 'assets/css/admin-navigation.css', dirname( __DIR__ ) . '/deprat-core.php' ),
        array(),
        '0.1.79'
    );
    wp_add_inline_style( 'deprat-admin-navigation', '.deprat-admin-menu .space-glb > a{background:linear-gradient(110deg,#277f79,#165752)}' );
    wp_enqueue_script(
        'deprat-admin-navigation',
        plugins_url( 'assets/js/admin-navigation.js', dirname( __DIR__ ) . '/deprat-core.php' ),
        array(),
        '0.1.79',
        true
    );
    wp_enqueue_style(
        'deprat-admin-screen-polish',
        plugins_url( 'assets/css/admin-screen-polish.css', dirname( __DIR__ ) . '/deprat-core.php' ),
        array( 'deprat-admin-navigation' ),
        '0.1.79'
    );
    wp_enqueue_script(
        'deprat-admin-screen-polish',
        plugins_url( 'assets/js/admin-screen-polish.js', dirname( __DIR__ ) . '/deprat-core.php' ),
        array( 'deprat-admin-navigation' ),
        '0.1.79',
        true
    );
    wp_add_inline_script(
        'deprat-admin-navigation',
        'window.depratAdminNavigation=' . wp_json_encode( array(
            'classicUrl' => deprat_admin_menu_mode_url( 'classic' ),
            'logoUrl' => (int) get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ) : '',
            'dashboardUrl' => admin_url( 'index.php' ),
            'productUrl' => admin_url( 'edit.php?post_type=product' ),
            // Sur post.php?action=edit, l'URL ne contient pas post_type :
            // communiquer le type réel du produit au menu métier.
            'currentPostType' => (string) ( get_current_screen() && get_current_screen()->post_type ? get_current_screen()->post_type : '' ),
            'ordersUrl' => admin_url( 'admin.php?page=wc-orders' ),
            'settingsUrl' => admin_url( 'admin.php?page=deprat-shop-settings' ),
            'clientUrl' => admin_url( 'users.php?deprat_view=clients' ),
            'adminUsersUrl' => admin_url( 'users.php?deprat_view=admins' ),
            'pendingUrl' => admin_url( 'users.php?deprat_view=clients&role=deprat_pending' ),
            'pendingCount' => (int) ( count_users()['avail_roles']['deprat_pending'] ?? 0 ),
            'advActionCount' => deprat_admin_adv_action_count(),
            'marketingUrl' => admin_url( 'admin.php?page=wc-admin&path=/marketing' ),
            'homeSlideUrl' => admin_url( 'edit.php?post_type=deprat_slide' ),
            'blogUrl' => admin_url( 'edit.php' ),
            'pagesUrl' => admin_url( 'edit.php?post_type=page' ),
            'addPageUrl' => admin_url( 'post-new.php?post_type=page' ),
            'mediaUrl' => admin_url( 'upload.php' ),
        ) ) . ';',
        'before'
    );
} );

/**
 * Tableau de bord DEPRAT : retirer uniquement les boîtes superflues de
 * l'écran administrateur, sans désactiver les extensions correspondantes.
 */
add_action( 'wp_dashboard_setup', static function () {
    if ( ! deprat_admin_design_enabled() ) { return; }
    $ids = array(
        'dashboard_recent_comments',
        'dashboard_quick_press',
        'wpforms_reports_widget_lite',
        'wpforms_dashboard_widget',
        'wpforms_reports_widget',
        'wpforms_tasks_widget',
        'wpforms_welcome_widget',
    );
    foreach ( $ids as $id ) {
        foreach ( array( 'normal', 'side', 'column3', 'column4' ) as $context ) {
            remove_meta_box( $id, 'dashboard', $context );
        }
    }
}, PHP_INT_MAX );


/**
 * Styliser seulement les véritables listes de contenu DEPRAT : Pages,
 * Articles, Slides et Médias. Les écrans d'édition Elementor/WooCommerce
 * restent natifs pour préserver leur fonctionnement.
 */
add_filter( 'admin_body_class', static function ( $classes ) {
    if ( ! deprat_admin_design_enabled() ) { return $classes; }
    $screen = get_current_screen();
    if ( ! $screen ) { return $classes; }
    $id = (string) $screen->id;
    if ( in_array( $id, array(
        'edit-post', 'edit-page', 'edit-deprat_slide', 'upload',
    ), true ) ) {
        $classes .= ' deprat-editorial-list';
    }
    return $classes;
} );
