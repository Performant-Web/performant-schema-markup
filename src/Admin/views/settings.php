<?php
/**
 * The Settings tab: the kinds, article types, organisation details and Switch everything off (SPEC §8 F4, F5, F6, F7).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_view Screen::view().
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;

defined( 'ABSPATH' ) || exit;

$perfschema_view = isset( $perfschema_view ) && is_array( $perfschema_view ) ? $perfschema_view : array();

$perfschema_settings = $perfschema_view['settings'];
$perfschema_plan     = $perfschema_view['plan'];
?>
<h2><?php esc_html_e( 'What is added', 'performant-schema-markup' ); ?></h2>
<?php foreach ( array( 'organization', 'article', 'product' ) as $perfschema_kind ) : ?>
	<?php
	$perfschema_can  = Screen::can_switch( $perfschema_plan, $perfschema_kind );
	$perfschema_left = Plan::left_out_line( $perfschema_kind );
	?>
	<div class="perfschema-kind" data-perfschema-settings-kind="<?php echo esc_attr( $perfschema_kind ); ?>">
		<p>
			<label>
				<input type="checkbox" data-perfschema-kind="<?php echo esc_attr( $perfschema_kind ); ?>"<?php checked( ! empty( $perfschema_settings['kinds'][ $perfschema_kind ] ) ); ?><?php disabled( ! $perfschema_can ); ?>>
				<strong><?php echo esc_html( Rules::KINDS[ $perfschema_kind ]['name'] ); ?></strong>
			</label>
			<br><?php echo esc_html( Plan::line( $perfschema_kind ) ); ?>
			<?php if ( 'leave' === ( $perfschema_plan[ $perfschema_kind ]['plan'] ?? '' ) ) : ?>
				<br><?php esc_html_e( 'Switch that off and check again to use ours.', 'performant-schema-markup' ); ?>
			<?php endif; ?>
			<?php if ( null !== $perfschema_left ) : ?>
				<br><?php echo esc_html( $perfschema_left ); ?>
			<?php endif; ?>
		</p>
		<?php foreach ( Settings::left_out( $perfschema_kind ) as $perfschema_property => $perfschema_mark ) : ?>
			<?php
			if ( 'hand' !== $perfschema_mark ) {
				continue;
			}
			$perfschema_body = array(
				'add_it_again' => array(
					'kind'     => $perfschema_kind,
					'property' => (string) $perfschema_property,
				),
			);
			?>
			<p>
				<code><?php echo esc_html( (string) $perfschema_property ); ?></code>
				<button type="button" class="button" data-perfschema-settings="<?php echo esc_attr( (string) wp_json_encode( $perfschema_body ) ); ?>"><?php esc_html_e( 'Add it again', 'performant-schema-markup' ); ?></button>
			</p>
		<?php endforeach; ?>
	</div>
<?php endforeach; ?>

<h2><?php esc_html_e( 'Article types', 'performant-schema-markup' ); ?></h2>
<table class="form-table" role="presentation">
	<?php foreach ( $perfschema_view['types'] as $perfschema_type => $perfschema_label ) : ?>
		<?php
		if ( 'product' === $perfschema_type ) {
			continue;
		}
		$perfschema_current = Settings::article_type( (string) $perfschema_type );
		?>
		<tr>
			<th scope="row"><label for="perfschema-article-<?php echo esc_attr( $perfschema_type ); ?>"><?php echo esc_html( $perfschema_label ); ?></label></th>
			<td>
				<select id="perfschema-article-<?php echo esc_attr( $perfschema_type ); ?>" data-perfschema-article-type="<?php echo esc_attr( $perfschema_type ); ?>">
					<option value=""><?php esc_html_e( 'None', 'performant-schema-markup' ); ?></option>
					<?php foreach ( Settings::ARTICLE_TYPES as $perfschema_option ) : ?>
						<option value="<?php echo esc_attr( $perfschema_option ); ?>"<?php selected( $perfschema_option, $perfschema_current ); ?>><?php echo esc_html( $perfschema_option ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( null !== $perfschema_current && Settings::is_pending( (string) $perfschema_type ) ) : ?>
					<p class="description">
						<?php
						/* translators: 1: article type, such as BlogPosting, 2: post type name. */
						echo esc_html( sprintf( __( 'Check again to add %1$s to %2$s.', 'performant-schema-markup' ), $perfschema_current, $perfschema_label ) );
						?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
</table>

<p>
	<label>
		<input type="checkbox" data-perfschema-check-archives<?php checked( ! empty( $perfschema_settings['check_archives'] ) ); ?>>
		<?php esc_html_e( 'Also check category, tag and other archive pages', 'performant-schema-markup' ); ?>
	</label>
</p>

<?php require __DIR__ . '/organization.php'; ?>

<p>
	<?php if ( ! empty( $perfschema_settings['enabled'] ) ) : ?>
		<button type="button" class="button" data-perfschema-route="/disable"><?php esc_html_e( 'Switch everything off', 'performant-schema-markup' ); ?></button>
	<?php elseif ( array() !== $perfschema_plan ) : ?>
		<button type="button" class="button button-primary" data-perfschema-route="/enable"><?php esc_html_e( 'Switch on', 'performant-schema-markup' ); ?></button>
	<?php endif; ?>
</p>
