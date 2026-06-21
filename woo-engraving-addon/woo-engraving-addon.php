<?php
/**
 * Plugin Name: WooCommerce Product Engraving Addon
 * Description: Adds an engraving option (text, photo, or QR code) to products in selected categories.
 * Version: 1.3.0
 * Author: Tino Makoni
 * Text Domain: woo-engraving-addon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

/**
 * 1. Settings tab under WooCommerce > Settings > Engraving
 */
add_filter( 'woocommerce_settings_tabs_array', 'wea_add_settings_tab', 50 );
function wea_add_settings_tab( $settings_tabs ) {
	$settings_tabs['engraving'] = __( 'Engraving', 'woo-engraving-addon' );
	return $settings_tabs;
}

add_action( 'woocommerce_settings_tabs_engraving', 'wea_settings_tab' );
function wea_settings_tab() {
	woocommerce_admin_fields( wea_get_settings() );
}

add_action( 'woocommerce_update_options_engraving', 'wea_update_settings' );
function wea_update_settings() {
	woocommerce_update_options( wea_get_settings() );
}

function wea_get_settings() {
	$categories = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
	) );

	$category_options = array();
	if ( ! is_wp_error( $categories ) ) {
		foreach ( $categories as $category ) {
			$category_options[ $category->term_id ] = $category->name;
		}
	}

	$settings = array(
		'section_title' => array(
			'name' => __( 'Engraving Settings', 'woo-engraving-addon' ),
			'type' => 'title',
			'desc' => __( 'Choose which product categories should automatically show the engraving option. Products in these categories get a text field by default. If a product is also tagged "image", customers can choose Text, Photo, or QR Code instead.', 'woo-engraving-addon' ),
			'id'   => 'wea_settings_section_title',
		),
		'engraving_categories' => array(
			'name'    => __( 'Categories with Engraving', 'woo-engraving-addon' ),
			'type'    => 'multiselect',
			'class'   => 'wc-enhanced-select',
			'css'     => 'min-width: 350px;',
			'desc'    => __( 'Select all categories that should show the engraving option.', 'woo-engraving-addon' ),
			'id'      => 'wea_engraving_categories',
			'options' => $category_options,
		),
		'section_end' => array(
			'type' => 'sectionend',
			'id'   => 'wea_settings_section_end',
		),
	);

	return apply_filters( 'wea_settings', $settings );
}

/**
 * Helper: does this product belong to a category with engraving enabled?
 */
function wea_product_has_engraving( $product_id ) {
	$enabled_categories = get_option( 'wea_engraving_categories', array() );

	if ( empty( $enabled_categories ) ) {
		return false;
	}

	return has_term( $enabled_categories, 'product_cat', $product_id );
}

/**
 * Helper: get the engraving upcharge for a given product + engraving type.
 */
function wea_get_engraving_fee( $product_id, $type ) {
	if ( 'text' === $type ) {
		return 0;
	}

	// Adjust these slugs if your actual category slugs differ.
	$premium_categories = array( 'bracelets', 'necklaces' );
	$is_premium         = has_term( $premium_categories, 'product_cat', $product_id );

	if ( 'photo' === $type ) {
		return $is_premium ? 100 : 50;
	}

	if ( 'qr' === $type ) {
		return 50; // Same for both, but kept explicit in case that changes later.
	}

	return 0;
}

/**
 * 2. Front-end display
 */
add_action( 'woocommerce_before_add_to_cart_button', 'wea_display_fields' );
function wea_display_fields() {
	global $product;

	if ( ! $product ) {
		return;
	}

	$product_id = $product->get_id();

	if ( ! wea_product_has_engraving( $product_id ) ) {
		return;
	}

	$has_image_option = has_term( 'image', 'product_tag', $product_id );

	$base_price_html = $product->get_price_html();

	$photo_fee = wea_get_engraving_fee( $product_id, 'photo' );
	$qr_fee    = wea_get_engraving_fee( $product_id, 'qr' );

	$photo_price_html = '';
	$qr_price_html    = '';

	if ( $has_image_option ) {
		$photo_price_html = wc_price( wc_get_price_to_display( $product, array( 'price' => $product->get_price() + $photo_fee ) ) );
		$qr_price_html    = wc_price( wc_get_price_to_display( $product, array( 'price' => $product->get_price() + $qr_fee ) ) );
	}
	?>
	<style>
	.wea-segmented {
		display: inline-flex;
		border: 1px solid #ddd;
		border-radius: 6px;
		overflow: hidden;
		margin-bottom: 10px;
	}
	.wea-segment {
		margin: 0;
	}
	.wea-segment span {
		display: block;
		padding: 8px 18px;
		cursor: pointer;
		font-size: 14px;
		transition: background 0.15s ease, color 0.15s ease;
	}
	.wea-segment:not(:last-child) span {
		border-right: 1px solid #ddd;
	}
	.wea-segment input:checked + span {
		background: #222;
		color: #fff;
	}
	</style>

	<div
		class="wea-engraving-option"
		id="wea_engraving_wrapper"
		data-base-price="<?php echo esc_attr( $base_price_html ); ?>"
		data-photo-price="<?php echo esc_attr( $photo_price_html ); ?>"
		data-qr-price="<?php echo esc_attr( $qr_price_html ); ?>"
		style="margin: 15px 0; padding: 12px; border: 1px solid #ddd; border-radius: 4px;"
	>
		<p style="font-weight:600; margin-bottom:8px;"><?php esc_html_e( 'Personalize this product', 'woo-engraving-addon' ); ?></p>

		<input type="hidden" name="engraving_wanted" value="1" />

		<div id="wea_inner_fields">

			<?php if ( $has_image_option ) : ?>
				<div class="wea-segmented">
					<label class="wea-segment">
						<input type="radio" name="engraving_type" value="text" checked="checked" style="display:none;" />
						<span><?php esc_html_e( 'Text', 'woo-engraving-addon' ); ?> </span>
					</label>
					<label class="wea-segment">
						<input type="radio" name="engraving_type" value="qr" style="display:none;" />
						<span><?php esc_html_e( 'QR Code', 'woo-engraving-addon' ); ?> (R<?php echo esc_html( $qr_fee ); ?>)</span>
					</label>
					<label class="wea-segment">
						<input type="radio" name="engraving_type" value="photo" style="display:none;" />
						<span><?php esc_html_e( 'Photo', 'woo-engraving-addon' ); ?> (R<?php echo esc_html( $photo_fee ); ?>)</span>
					</label>
				</div>
			<?php else : ?>
				<input type="hidden" name="engraving_type" value="text" />
			<?php endif; ?>

			<div id="wea_text_field" style="margin-top:10px;">
				<label for="wea_engraving_text" style="display:block; margin-bottom:4px;">
					<?php esc_html_e( 'Engraving text', 'woo-engraving-addon' ); ?>
				</label>
				<input type="text" name="engraving_text" id="wea_engraving_text" style="width:100%; max-width:400px;" />
			</div>

			<?php if ( $has_image_option ) : ?>
			<div id="wea_photo_field" style="margin-top:10px; display:none;">
				<label for="wea_engraving_photo" style="display:block; margin-bottom:4px;">
					<?php esc_html_e( 'Upload a photo', 'woo-engraving-addon' ); ?>
				</label>
				<input type="file" name="engraving_photo" id="wea_engraving_photo" accept="image/*" style="padding:6px 0;" />
			</div>

			<div id="wea_qr_field" style="margin-top:10px; display:none;">
				<label for="wea_qr_value" style="display:block; margin-bottom:4px;">
					<?php esc_html_e( 'QR Code Link/Text', 'woo-engraving-addon' ); ?>
				</label>
				<input type="text" name="qr_value" id="wea_qr_value" style="width:100%; max-width:400px;" placeholder="https://" />
			</div>
			<?php endif; ?>

		</div>
	</div>

	<?php if ( $has_image_option ) : ?>
	<script>
	( function() {
		document.addEventListener( 'DOMContentLoaded', function () {
			var form = document.querySelector( 'form.cart' );
			if ( form ) {
				form.setAttribute( 'enctype', 'multipart/form-data' );
			}

			var wrapper = document.getElementById( 'wea_engraving_wrapper' );
			var summary = form ? form.closest( '.summary' ) : null;
			var priceEl = summary ? summary.querySelector( '.price' ) : null;

			function updatePrice() {
				if ( ! priceEl || ! wrapper ) return;
				var selected = document.querySelector( 'input[name="engraving_type"]:checked' );
				if ( ! selected ) {
					priceEl.innerHTML = wrapper.dataset.basePrice;
					return;
				}
				if ( selected.value === 'photo' && wrapper.dataset.photoPrice ) {
					priceEl.innerHTML = wrapper.dataset.photoPrice;
				} else if ( selected.value === 'qr' && wrapper.dataset.qrPrice ) {
					priceEl.innerHTML = wrapper.dataset.qrPrice;
				} else {
					priceEl.innerHTML = wrapper.dataset.basePrice;
				}
			}

			var radios     = document.querySelectorAll( 'input[name="engraving_type"]' );
			var textField  = document.getElementById( 'wea_text_field' );
			var photoField = document.getElementById( 'wea_photo_field' );
			var qrField    = document.getElementById( 'wea_qr_field' );

			function toggleFields() {
				var selected = document.querySelector( 'input[name="engraving_type"]:checked' );
				if ( ! selected ) return;

				textField.style.display  = 'none';
				photoField.style.display = 'none';
				qrField.style.display    = 'none';

				if ( selected.value === 'photo' ) {
					photoField.style.display = 'block';
				} else if ( selected.value === 'qr' ) {
					qrField.style.display = 'block';
				} else {
					textField.style.display = 'block';
				}

				updatePrice();
			}

			radios.forEach( function ( radio ) {
				radio.addEventListener( 'change', toggleFields );
			} );

			// var qrSubtypeRadios = document.querySelectorAll( 'input[name="qr_subtype"]' );
			// var qrLabel = document.getElementById( 'wea_qr_label' );
			// var qrInput = document.getElementById( 'wea_qr_value' );

			// function updateQrLabel() {
			// 	var selected = document.querySelector( 'input[name="qr_subtype"]:checked' );
			// 	if ( ! selected ) return;
			// 	if ( selected.value === 'text' ) {
			// 		qrLabel.textContent = '<?php echo esc_js( __( 'QR Code Text', 'woo-engraving-addon' ) ); ?>';
			// 		qrInput.placeholder = '';
			// 	} else {
			// 		qrLabel.textContent = '<?php echo esc_js( __( 'QR Code Link', 'woo-engraving-addon' ) ); ?>';
			// 		qrInput.placeholder = 'https://';
			// 	}
			// }

			// qrSubtypeRadios.forEach( function ( radio ) {
			// 	radio.addEventListener( 'change', updateQrLabel );
			// } );

			toggleFields(); // Set correct initial state.
		} );
	} )();
	</script>
	<?php endif; ?>
	<?php
}

/**
 * 3. Validate before allowing add-to-cart
 */
add_filter( 'woocommerce_add_to_cart_validation', 'wea_validate_fields', 10, 3 );
function wea_validate_fields( $passed, $product_id, $quantity ) {
	if ( ! wea_product_has_engraving( $product_id ) ) {
		return $passed;
	}

	if ( empty( $_POST['engraving_wanted'] ) ) {
		return $passed;
	}

	$type = isset( $_POST['engraving_type'] ) ? sanitize_text_field( $_POST['engraving_type'] ) : 'text';

	if ( 'photo' === $type ) {
		if ( empty( $_FILES['engraving_photo']['name'] ) ) {
			wc_add_notice( __( 'Please upload a photo, or switch to a different option.', 'woo-engraving-addon' ), 'error' );
			return false;
		}

		$file          = $_FILES['engraving_photo'];
		$allowed_types = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );

		if ( ! in_array( $file['type'], $allowed_types, true ) ) {
			wc_add_notice( __( 'Please upload a valid image file (JPG, PNG, GIF, or WEBP).', 'woo-engraving-addon' ), 'error' );
			return false;
		}

		if ( $file['size'] > 5 * 1024 * 1024 ) {
			wc_add_notice( __( 'Image file must be smaller than 5MB.', 'woo-engraving-addon' ), 'error' );
			return false;
		}
	} elseif ( 'qr' === $type ) {
		if ( empty( $_POST['qr_value'] ) ) {
			wc_add_notice( __( 'Please enter a link or text for your QR code.', 'woo-engraving-addon' ), 'error' );
			return false;
		}
	} else {
		if ( empty( $_POST['engraving_text'] ) ) {
			wc_add_notice( __( 'Please enter your engraving text.', 'woo-engraving-addon' ), 'error' );
			return false;
		}
	}

	return $passed;
}

/**
 * 4. Attach engraving data to the cart item
 */
add_filter( 'woocommerce_add_cart_item_data', 'wea_add_cart_item_data', 10, 2 );
function wea_add_cart_item_data( $cart_item_data, $product_id ) {
	if ( ! wea_product_has_engraving( $product_id ) ) {
		return $cart_item_data;
	}

	if ( empty( $_POST['engraving_wanted'] ) ) {
		return $cart_item_data;
	}

	$type = isset( $_POST['engraving_type'] ) ? sanitize_text_field( $_POST['engraving_type'] ) : 'text';
	$cart_item_data['engraving_type'] = $type;

	if ( 'photo' === $type && ! empty( $_FILES['engraving_photo']['name'] ) ) {
		$uploaded_url = wea_handle_upload( $_FILES['engraving_photo'] );
		if ( $uploaded_url ) {
			$cart_item_data['engraving_photo'] = $uploaded_url;
		}
	} elseif ( 'qr' === $type && ! empty( $_POST['qr_value'] ) ) {
		$cart_item_data['qr_value']   = sanitize_text_field( wp_unslash( $_POST['qr_value'] ) );
	} elseif ( ! empty( $_POST['engraving_text'] ) ) {
		$cart_item_data['engraving_text'] = sanitize_text_field( wp_unslash( $_POST['engraving_text'] ) );
	}

	if ( isset( $cart_item_data['engraving_text'] ) || isset( $cart_item_data['engraving_photo'] ) || isset( $cart_item_data['qr_value'] ) ) {
		$cart_item_data['unique_key'] = md5( microtime() . wp_rand() );
	}

	return $cart_item_data;
}

/**
 * Handles the actual file upload using WordPress's native upload handler.
 */
function wea_handle_upload( $file ) {
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	$upload_overrides = array( 'test_form' => false );
	$movefile = wp_handle_upload( $file, $upload_overrides );

	if ( $movefile && ! isset( $movefile['error'] ) ) {
		return $movefile['url'];
	}

	return false;
}

/**
 * 5. Show engraving details in the cart and checkout review
 */
add_filter( 'woocommerce_get_item_data', 'wea_display_cart_item_data', 10, 2 );
function wea_display_cart_item_data( $item_data, $cart_item ) {
	if ( ! empty( $cart_item['engraving_text'] ) ) {
		$item_data[] = array(
			'key'   => __( 'Engraving Text', 'woo-engraving-addon' ),
			'value' => esc_html( $cart_item['engraving_text'] ),
		);
	}

	if ( ! empty( $cart_item['engraving_photo'] ) ) {
		$item_data[] = array(
			'key'   => __( 'Engraving Photo', 'woo-engraving-addon' ),
			'value' => '<a href="' . esc_url( $cart_item['engraving_photo'] ) . '" target="_blank">' . esc_html__( 'View uploaded photo', 'woo-engraving-addon' ) . '</a>',
		);
	}

	if ( ! empty( $cart_item['qr_value'] ) ) {
		$item_data[] = array(
			'key'   => $qr_label,
			'value' => esc_html( $cart_item['qr_value'] ),
		);
	}

	return $item_data;
}

/**
 * 6. Persist engraving details onto the order line item
 */
add_action( 'woocommerce_checkout_create_order_line_item', 'wea_add_order_item_meta', 10, 4 );
function wea_add_order_item_meta( $item, $cart_item_key, $values, $order ) {
	if ( ! empty( $values['engraving_text'] ) ) {
		$item->add_meta_data( __( 'Engraving Text', 'woo-engraving-addon' ), $values['engraving_text'] );
	}

	if ( ! empty( $values['engraving_photo'] ) ) {
		$item->add_meta_data( __( 'Engraving Photo', 'woo-engraving-addon' ), $values['engraving_photo'] );
	}

	if ( ! empty( $values['qr_value'] ) ) {
		$item->add_meta_data( __( 'QR Code Link/Text', 'woo-engraving-addon' ), $values['qr_value'] );
	}
}

/**
 * 7. Add an extra fee for photo engraving only
 */
add_action( 'woocommerce_cart_calculate_fees', 'wea_add_engraving_fee', 10, 1 );
function wea_add_engraving_fee( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}

	$fee_total = 0;

	foreach ( $cart->get_cart() as $cart_item ) {
		if ( ! empty( $cart_item['engraving_type'] ) ) {
			$fee = wea_get_engraving_fee( $cart_item['product_id'], $cart_item['engraving_type'] );
			$fee_total += $fee * $cart_item['quantity'];
		}
	}

	if ( $fee_total > 0 ) {
		$cart->add_fee( __( 'Personalization Fee', 'woo-engraving-addon' ), $fee_total );
	}
}