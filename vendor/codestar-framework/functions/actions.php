<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
// Modified by bPlugins (2026): see CHANGES.md in the framework folder. Based on Codestar Framework 2.3.1, GPLv2.
/**
 *
 * Backup access: only an options page registered with CSF, and only for users with its capability.
 *
 */
if ( ! function_exists( 'csf_backup_allowed' ) ) {
  function csf_backup_allowed( $unique ) {

    $pages = ( class_exists( 'CSF' ) && ! empty( CSF::$args['admin_options'] ) ) ? CSF::$args['admin_options'] : array();

    if ( empty( $unique ) || ! isset( $pages[ $unique ] ) ) {
      return false;
    }

    // Only pages that show a backup field offer import, export and reset.
    $has_backup = false;
    foreach ( csf_backup_fields( $unique ) as $field ) {
      if ( isset( $field['type'] ) && $field['type'] === 'backup' ) {
        $has_backup = true;
        break;
      }
    }
    if ( ! $has_backup ) {
      return false;
    }

    $args       = $pages[ $unique ];
    $capability = ( ! empty( $args['menu_capability'] ) ) ? $args['menu_capability'] : 'manage_options';

    // The backup handlers read and write with *_option(), so only pages stored there qualify.
    if ( ! empty( $args['database'] ) && $args['database'] !== 'options' ) {
      return false;
    }

    return current_user_can( $capability );

  }
}

/**
 *
 * Top-level fields of an options page, as CSF_Options::pre_fields() lists them.
 *
 */
if ( ! function_exists( 'csf_backup_fields' ) ) {
  function csf_backup_fields( $unique ) {

    $fields   = array();
    $sections = ( class_exists( 'CSF' ) && ! empty( CSF::$args['sections'][ $unique ] ) ) ? CSF::$args['sections'][ $unique ] : array();

    foreach ( $sections as $section ) {
      if ( ! empty( $section['fields'] ) && is_array( $section['fields'] ) ) {
        foreach ( $section['fields'] as $field ) {
          $fields[] = $field;
        }
      }
    }

    return $fields;

  }
}

/**
 *
 * Imported values go through each field's sanitize and validate, like a normal save; unknown keys are dropped.
 *
 */
if ( ! function_exists( 'csf_backup_sanitize' ) ) {
  function csf_backup_sanitize( $unique, $input ) {

    $old  = get_option( $unique, array() );
    $old  = is_array( $old ) ? $old : array();
    $data = array();

    foreach ( csf_backup_fields( $unique ) as $field ) {

      if ( empty( $field['id'] ) ) {
        continue;
      }

      $field_id    = $field['id'];
      $field_value = isset( $input[ $field_id ] ) ? $input[ $field_id ] : '';

      if ( ! isset( $field['sanitize'] ) ) {
        $data[ $field_id ] = is_array( $field_value ) ? wp_kses_post_deep( $field_value ) : wp_kses_post( $field_value );
      } else if ( is_callable( $field['sanitize'] ) ) {
        $data[ $field_id ] = call_user_func( $field['sanitize'], $field_value );
      } else {
        $data[ $field_id ] = $field_value;
      }

      if ( isset( $field['validate'] ) && is_callable( $field['validate'] ) ) {
        $has_validated = call_user_func( $field['validate'], $field_value );
        if ( ! empty( $has_validated ) ) {
          $data[ $field_id ] = isset( $old[ $field_id ] ) ? $old[ $field_id ] : '';
        }
      }

    }

    return $data;

  }
}

/**
 *
 * Export
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_export' ) ) {
  function csf_export() {

    $nonce  = ( ! empty( $_GET[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_GET[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'unique' ] ) ) : '';

    // Capability first (csf_backup_allowed() ends in current_user_can()); a nonce is not authorization.
    if ( ! csf_backup_allowed( $unique ) ) {
      wp_die( esc_html__( 'Error: You do not have permission to do that.', 'csf' ), '', array( 'response' => 403 ) );
    }

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' . $unique ) ) {
      wp_die( esc_html__( 'Error: Invalid nonce verification.', 'csf' ), '', array( 'response' => 403 ) );
    }

    // Export
    header('Content-Type: application/json');
    header('Content-disposition: attachment; filename=backup-'. gmdate( 'd-m-Y' ) .'.json');
    header('Content-Transfer-Encoding: binary');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo wp_json_encode( get_option( $unique ) );

    die();

  }
  add_action( 'wp_ajax_csf-export', 'csf_export' );
}

/**
 *
 * Import Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_import_ajax' ) ) {
  function csf_import_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'unique' ] ) ) : '';
    $raw    = ( isset( $_POST[ 'data' ] ) && is_string( $_POST[ 'data' ] ) ) ? trim( wp_unslash( $_POST[ 'data' ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, sanitized per field by csf_backup_sanitize().
    $data   = ( $raw !== '' ) ? json_decode( $raw, true ) : array();

    // Capability first (csf_backup_allowed() ends in current_user_can()); a nonce is not authorization.
    if ( ! csf_backup_allowed( $unique ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'csf' ) ), 403 );
    }

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' . $unique ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'csf' ) ), 403 );
    }

    if ( empty( $data ) || ! is_array( $data ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: The response is not a valid JSON response.', 'csf' ) ) );
    }

    // Success
    update_option( $unique, csf_backup_sanitize( $unique, $data ) );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_csf-import', 'csf_import_ajax' );
}

/**
 *
 * Reset Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_reset_ajax' ) ) {
  function csf_reset_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'unique' ] ) ) : '';

    // Capability first (csf_backup_allowed() ends in current_user_can()); a nonce is not authorization.
    if ( ! csf_backup_allowed( $unique ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'csf' ) ), 403 );
    }

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' . $unique ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'csf' ) ), 403 );
    }

    // Success
    delete_option( $unique );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_csf-reset', 'csf_reset_ajax' );
}

/**
 *
 * Chosen Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_chosen_ajax' ) ) {
  function csf_chosen_ajax() {

    $nonce = ( isset( $_POST[ 'nonce' ] ) && is_string( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $type  = ( isset( $_POST[ 'type' ] ) && is_string( $_POST[ 'type' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'type' ] ) ) : '';
    $term  = ( isset( $_POST[ 'term' ] ) && is_string( $_POST[ 'term' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'term' ] ) ) : '';
    $args  = ( isset( $_POST[ 'query_args' ] ) && is_string( $_POST[ 'query_args' ] ) ) ? wp_unslash( $_POST[ 'query_args' ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, accepted only if it matches the signature below.
    $sig   = ( isset( $_POST[ 'sig' ] ) && is_string( $_POST[ 'sig' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'sig' ] ) ) : '';

    $capability = apply_filters( 'csf_chosen_ajax_capability', 'manage_options' );

    if ( ! current_user_can( $capability ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'csf' ) ) );
    }

    if ( ! wp_verify_nonce( $nonce, 'csf_chosen_ajax_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'csf' ) ) );
    }

    if ( empty( $type ) || empty( $term ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid term ID.', 'csf' ) ) );
    }

    // The request never chooses what runs: type and query args must be the pair a field printed (csf_chosen_sign()).
    if ( ! hash_equals( csf_chosen_sign( $type, $args ), $sig ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'csf' ) ) );
    }

    $query = ( $args !== '' ) ? json_decode( $args, true ) : array();
    $query = is_array( $query ) ? $query : array();

    // Success
    $options = CSF_Fields::field_data( $type, $term, $query );

    wp_send_json_success( $options );

  }
  add_action( 'wp_ajax_csf-chosen', 'csf_chosen_ajax' );
}

/**
 *
 * Signs the data source (type) and query args an ajax select prints, so the AJAX handler accepts only those.
 *
 */
if ( ! function_exists( 'csf_chosen_sign' ) ) {
  function csf_chosen_sign( $type, $query_args_json ) {
    return hash_hmac( 'sha256', 'csf-chosen|' . $type . '|' . $query_args_json, wp_salt( 'nonce' ) );
  }
}
