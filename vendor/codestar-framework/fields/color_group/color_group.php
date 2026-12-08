<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
// Modified by bPlugins (2026): see CHANGES.md in the framework folder. Based on Codestar Framework 2.3.1, GPLv2.
/**
 *
 * Field: color_group
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'CSF_Field_color_group' ) ) {
  class CSF_Field_color_group extends CSF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $options = ( ! empty( $this->field['options'] ) ) ? $this->field['options'] : array();

      echo wp_kses( $this->field_before(), CSF::allowed_html() );

      if ( ! empty( $options ) ) {
        foreach ( $options as $key => $option ) {

          $color_value  = ( ! empty( $this->value[$key] ) ) ? $this->value[$key] : '';
          $default_attr = ( ! empty( $this->field['default'][$key] ) ) ? ' data-default-color="'. esc_attr( $this->field['default'][$key] ) .'"' : '';

          echo '<div class="csf--left csf-field-color">';
          echo wp_kses( '<div class="csf--title">'. $option .'</div>', CSF::allowed_html() );
          echo wp_kses( '<input type="text" name="'. esc_attr( $this->field_name( '['. $key .']' ) ) .'" value="'. esc_attr( $color_value ) .'" class="csf-color"'. $default_attr . $this->field_attributes() .'/>', CSF::allowed_html() );
          echo '</div>';

        }
      }

      echo wp_kses( $this->field_after(), CSF::allowed_html() );

    }

  }
}
