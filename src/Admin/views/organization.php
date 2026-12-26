<?php
/**
 * The organisation form (SPEC §8 F6). Saved through POST /organization by the screen's script.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Settings;

defined( 'ABSPATH' ) || exit;

$perfschema_org    = Settings::organization();
$perfschema_fields = array(
	'name'           => array( __( 'Name', 'performant-schema-markup' ), 200, 'text' ),
	'telephone'      => array( __( 'Phone', 'performant-schema-markup' ), 40, 'tel' ),
	'email'          => array( __( 'Email', 'performant-schema-markup' ), 0, 'email' ),
	'street_address' => array( __( 'Street address', 'performant-schema-markup' ), 200, 'text' ),
	'locality'       => array( __( 'City', 'performant-schema-markup' ), 100, 'text' ),
	'region'         => array( __( 'Region', 'performant-schema-markup' ), 100, 'text' ),
	'postal_code'    => array( __( 'Postcode', 'performant-schema-markup' ), 20, 'text' ),
);
$perfschema_types  = array(
	''              => __( 'None', 'performant-schema-markup' ),
	'LocalBusiness' => __( 'Local business', 'performant-schema-markup' ),
	'Store'         => __( 'Store', 'performant-schema-markup' ),
	'Restaurant'    => __( 'Restaurant', 'performant-schema-markup' ),
);
$perfschema_hours  = array_slice( (array) $perfschema_org['opening_hours'], 0, 14 );
if ( count( $perfschema_hours ) < 14 ) {
	$perfschema_hours[] = array(
		'days'   => array(),
		'opens'  => '',
		'closes' => '',
	);
}
$perfschema_logo  = is_array( $perfschema_org['logo'] ) ? $perfschema_org['logo'] : array();
$perfschema_links = array_pad( array_slice( array_map( 'strval', (array) $perfschema_org['same_as'] ), 0, 10 ), 10, '' );
?>
<h2><?php esc_html_e( 'Organisation details', 'performant-schema-markup' ); ?></h2>
<form data-perfschema-organization novalidate>
	<table class="form-table" role="presentation">
		<?php foreach ( $perfschema_fields as $perfschema_field => $perfschema_spec ) : ?>
			<tr data-perfschema-field="<?php echo esc_attr( $perfschema_field ); ?>">
				<th scope="row"><label for="perfschema-org-<?php echo esc_attr( $perfschema_field ); ?>"><?php echo esc_html( $perfschema_spec[0] ); ?></label></th>
				<td>
					<input type="<?php echo esc_attr( $perfschema_spec[2] ); ?>" class="regular-text" id="perfschema-org-<?php echo esc_attr( $perfschema_field ); ?>" name="<?php echo esc_attr( $perfschema_field ); ?>" value="<?php echo esc_attr( (string) $perfschema_org[ $perfschema_field ] ); ?>"<?php echo $perfschema_spec[1] > 0 ? ' maxlength="' . (int) $perfschema_spec[1] . '"' : ''; ?>>
					<p class="description" data-perfschema-field-note hidden></p>
				</td>
			</tr>
			<?php if ( 'postal_code' === $perfschema_field ) : ?>
				<tr data-perfschema-field="country">
					<th scope="row"><label for="perfschema-org-country"><?php esc_html_e( 'Country', 'performant-schema-markup' ); ?></label></th>
					<td>
						<select id="perfschema-org-country" name="country">
							<option value=""></option>
							<?php foreach ( Screen::countries() as $perfschema_code => $perfschema_country ) : ?>
								<option value="<?php echo esc_attr( $perfschema_code ); ?>"<?php selected( $perfschema_code, (string) $perfschema_org['country'] ); ?>><?php echo esc_html( $perfschema_country ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" data-perfschema-field-note hidden></p>
					</td>
				</tr>
			<?php endif; ?>
		<?php endforeach; ?>
		<tr data-perfschema-field="business_type">
			<th scope="row"><label for="perfschema-org-business-type"><?php esc_html_e( 'Business type', 'performant-schema-markup' ); ?></label></th>
			<td>
				<select id="perfschema-org-business-type" name="business_type">
					<?php foreach ( $perfschema_types as $perfschema_value => $perfschema_label ) : ?>
						<option value="<?php echo esc_attr( $perfschema_value ); ?>"<?php selected( $perfschema_value, (string) $perfschema_org['business_type'] ); ?>><?php echo esc_html( $perfschema_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description" data-perfschema-field-note hidden></p>
			</td>
		</tr>
		<tr data-perfschema-field="price_range">
			<th scope="row"><label for="perfschema-org-price-range"><?php esc_html_e( 'Price range', 'performant-schema-markup' ); ?></label></th>
			<td>
				<input type="text" class="regular-text" id="perfschema-org-price-range" name="price_range" maxlength="99" value="<?php echo esc_attr( (string) $perfschema_org['price_range'] ); ?>">
				<p class="description" data-perfschema-field-note hidden></p>
			</td>
		</tr>
		<tr data-perfschema-field="opening_hours">
			<th scope="row"><?php esc_html_e( 'Opening hours', 'performant-schema-markup' ); ?></th>
			<td>
				<?php foreach ( $perfschema_hours as $perfschema_i => $perfschema_row ) : ?>
					<fieldset data-perfschema-hours-row>
						<legend class="screen-reader-text">
							<?php /* translators: %d: row number. */ echo esc_html( sprintf( __( 'Opening hours, row %d', 'performant-schema-markup' ), $perfschema_i + 1 ) ); ?>
						</legend>
						<?php foreach ( \Performant\SchemaMarkup\OpeningHours::DAYS as $perfschema_day ) : ?>
							<label><input type="checkbox" name="hours[<?php echo (int) $perfschema_i; ?>][days][]" value="<?php echo esc_attr( $perfschema_day ); ?>"<?php checked( in_array( $perfschema_day, (array) $perfschema_row['days'], true ) ); ?>> <?php echo esc_html( substr( $perfschema_day, 0, 3 ) ); ?></label>
						<?php endforeach; ?>
						<label><?php esc_html_e( 'Opens', 'performant-schema-markup' ); ?> <input type="time" data-perfschema-opens name="hours[<?php echo (int) $perfschema_i; ?>][opens]" value="<?php echo esc_attr( (string) $perfschema_row['opens'] ); ?>"></label>
						<label><?php esc_html_e( 'Closes', 'performant-schema-markup' ); ?> <input type="time" data-perfschema-closes name="hours[<?php echo (int) $perfschema_i; ?>][closes]" value="<?php echo esc_attr( (string) $perfschema_row['closes'] ); ?>"></label>
					</fieldset>
				<?php endforeach; ?>
				<p class="description" data-perfschema-field-note hidden></p>
			</td>
		</tr>
		<tr data-perfschema-field="logo">
			<th scope="row"><?php esc_html_e( 'Logo', 'performant-schema-markup' ); ?></th>
			<td>
				<input type="hidden" name="logo" value="<?php echo (int) ( $perfschema_logo['id'] ?? 0 ); ?>">
				<img data-perfschema-logo-preview alt="" style="max-width:150px;height:auto;display:block" src="<?php echo esc_url( (string) ( $perfschema_logo['url'] ?? '' ) ); ?>"<?php echo empty( $perfschema_logo['url'] ) ? ' hidden' : ''; ?>>
				<button type="button" class="button" data-perfschema-logo><?php esc_html_e( 'Choose a logo', 'performant-schema-markup' ); ?></button>
				<button type="button" class="button-link" data-perfschema-logo-remove><?php esc_html_e( 'Remove', 'performant-schema-markup' ); ?></button>
				<p class="description" data-perfschema-field-note hidden></p>
			</td>
		</tr>
		<tr data-perfschema-field="same_as">
			<th scope="row"><?php esc_html_e( 'Profile links', 'performant-schema-markup' ); ?></th>
			<td>
				<?php foreach ( $perfschema_links as $perfschema_i => $perfschema_link ) : ?>
					<input type="url" class="regular-text" name="same_as[]" maxlength="300" value="<?php echo esc_attr( $perfschema_link ); ?>" aria-label="<?php /* translators: %d: link number. */ echo esc_attr( sprintf( __( 'Profile link %d', 'performant-schema-markup' ), $perfschema_i + 1 ) ); ?>"><br>
				<?php endforeach; ?>
				<p class="description" data-perfschema-field-note hidden></p>
			</td>
		</tr>
	</table>
	<p>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save organisation details', 'performant-schema-markup' ); ?></button>
		<span data-perfschema-org-message></span>
	</p>
</form>
