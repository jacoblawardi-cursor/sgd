<?php
/**
 * Plugin Name: SGD Sample Users
 * Description: Creates an admin and an employee user for demo purposes, plus a login widget.
 * Version: 1.0
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Prevent direct access.
}

// Register Employee, Direktur, Manager, and Teknisi roles on activation
function sgd_add_employee_role() {
    $subscriber = get_role( 'subscriber' );
    $base_caps  = $subscriber ? $subscriber->capabilities : [ 'read' => true ];
    $base_caps['upload_files'] = true;

    if ( ! get_role( 'employee' ) ) {
        add_role( 'employee', __( 'Employee', 'sgd-sample-users' ), $base_caps );
    }
    if ( ! get_role( 'direktur' ) ) {
        add_role( 'direktur', __( 'Direktur', 'sgd-sample-users' ), array_merge( $base_caps, [
            'sgd_create_project'  => true,
            'sgd_manage_projects' => true,
            'sgd_create_task'     => true,
            'sgd_verify_work'     => true,
        ] ) );
    }
    if ( ! get_role( 'manager' ) ) {
        add_role( 'manager', __( 'Manager', 'sgd-sample-users' ), array_merge( $base_caps, [
            'sgd_create_task' => true,
            'sgd_verify_work' => true,
        ] ) );
    }
    if ( ! get_role( 'teknisi' ) ) {
        add_role( 'teknisi', __( 'Teknisi', 'sgd-sample-users' ), $base_caps );
    }
}

// Create sample users on activation
function sgd_create_sample_users() {
    // Admin account (already created by WP installer, but ensure existence)
    $admin_email = 'admin@example.com';
    if ( ! email_exists( $admin_email ) ) {
        wp_insert_user( [
            'user_login' => 'admin',
            'user_pass'  => 'Admin123!',
            'user_email' => $admin_email,
            'role'       => 'administrator',
            'display_name' => 'Demo Admin',
        ] );
    }
    // Employee account 1
    $emp_email = 'employee@example.com';
    if ( ! email_exists( $emp_email ) ) {
        wp_insert_user( [
            'user_login' => 'employee',
            'user_pass'  => 'Emp123!',
            'user_email' => $emp_email,
            'role'       => 'employee',
            'display_name' => 'Demo Employee',
        ] );
    }
    // Employee account 2 (Jaina)
    $emp2_email = 'employee2@example.com';
    if ( ! email_exists( $emp2_email ) ) {
        wp_insert_user( [
            'user_login' => 'employee2',
            'user_pass'  => 'Emp123!',
            'user_email' => $emp2_email,
            'role'       => 'employee',
            'display_name' => 'Jaina the Archmage',
        ] );
    }
    // Employee account 3 (Sylvanas - Level 30 Hero)
    $emp3_email = 'employee3@example.com';
    if ( ! email_exists( $emp3_email ) ) {
        $u3 = wp_insert_user( [
            'user_login' => 'employee3',
            'user_pass'  => 'Emp123!',
            'user_email' => $emp3_email,
            'role'       => 'employee',
            'display_name' => 'Sylvanas the Ranger General',
        ] );
        if ( $u3 && ! is_wp_error( $u3 ) ) {
            update_user_meta( $u3, 'sgd_xp', 10350 ); // Level 30
            update_user_meta( $u3, 'sgd_job_class', 'Staff' );
            update_user_meta( $u3, 'sgd_avatar', '🏹' );
            update_user_meta( $u3, 'sgd_promotion_status', 'eligible' );
        }
    }
    // Employee account 4 (Thrall)
    $emp4_email = 'employee4@example.com';
    if ( ! email_exists( $emp4_email ) ) {
        $u4 = wp_insert_user( [
            'user_login' => 'employee4',
            'user_pass'  => 'Emp123!',
            'user_email' => $emp4_email,
            'role'       => 'employee',
            'display_name' => 'Thrall the Earth Warder',
        ] );
        if ( $u4 && ! is_wp_error( $u4 ) ) {
            update_user_meta( $u4, 'sgd_xp', 400 );
            update_user_meta( $u4, 'sgd_job_class', 'Staff' );
            update_user_meta( $u4, 'sgd_avatar', '⚡' );
        }
    }

    // Core Role Sample Accounts: direktur, manager, teknisi
    $core_samples = [
        [
            'user_login'   => 'direktur',
            'user_pass'    => 'Direktur123!',
            'user_email'   => 'direktur@example.com',
            'role'         => 'direktur',
            'display_name' => 'Reza Sunggiardi (Direktur)',
            'job_class'    => 'Direktur',
            'rpg_class'    => 'paladin',
            'avatar'       => '👑',
            'xp'           => 3200,
        ],
        [
            'user_login'   => 'manager',
            'user_pass'    => 'Manager123!',
            'user_email'   => 'manager@example.com',
            'role'         => 'manager',
            'display_name' => 'Rina Kusuma (Manager)',
            'job_class'    => 'Manager',
            'rpg_class'    => 'mage',
            'avatar'       => '💼',
            'xp'           => 1850,
        ],
        [
            'user_login'   => 'teknisi',
            'user_pass'    => 'Teknisi123!',
            'user_email'   => 'teknisi@example.com',
            'role'         => 'teknisi',
            'display_name' => 'Andi Pratama (Teknisi)',
            'job_class'    => 'Teknisi',
            'rpg_class'    => 'warrior',
            'avatar'       => '⚔️',
            'xp'           => 650,
        ],
    ];
    foreach ( $core_samples as $cs ) {
        if ( ! username_exists( $cs['user_login'] ) && ! email_exists( $cs['user_email'] ) ) {
            $cid = wp_insert_user( [
                'user_login'   => $cs['user_login'],
                'user_pass'    => $cs['user_pass'],
                'user_email'   => $cs['user_email'],
                'role'         => $cs['role'],
                'display_name' => $cs['display_name'],
            ] );
            if ( $cid && ! is_wp_error( $cid ) ) {
                update_user_meta( $cid, 'sgd_xp', $cs['xp'] );
                update_user_meta( $cid, 'sgd_job_class', $cs['job_class'] );
                update_user_meta( $cid, 'sgd_rpg_class', $cs['rpg_class'] );
                update_user_meta( $cid, 'sgd_avatar', $cs['avatar'] );
            }
        }
    }
}

function sgd_sample_users_activate() {
    sgd_add_employee_role();
    sgd_create_sample_users();
}
register_activation_hook( __FILE__, 'sgd_sample_users_activate' );

// Simple login widget
class SGD_Sample_Login_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct(
            'sgd_sample_login_widget',
            __( 'SGD Login', 'sgd-sample-users' ),
            [ 'description' => __( 'Shows a login/logout link.', 'sgd-sample-users' ) ]
        );
    }
    public function widget( $args, $instance ) {
        echo $args['before_widget'];
        if ( is_user_logged_in() ) {
            $user = wp_get_current_user();
            echo '<p>Welcome, ' . esc_html( $user->display_name ) . '!</p>';
            echo '<a href="' . esc_url( wp_logout_url( home_url() ) ) . '" class="button">Log out</a>';
        } else {
            echo '<a href="' . esc_url( wp_login_url() ) . '" class="button">Log in</a>';
        }
        echo $args['after_widget'];
    }
}
function sgd_register_login_widget() {
    register_widget( 'SGD_Sample_Login_Widget' );
}
add_action( 'widgets_init', 'sgd_register_login_widget' );
?>