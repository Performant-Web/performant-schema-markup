<?php
/**
 * The plan above the Pages list before Switch on (SPEC §8 F4, §14).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_view Screen::view().
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Plan;

defined( 'ABSPATH' ) || exit;

$perfschema_view = isset( $perfschema_view ) && is_array( $perfschema_view ) ? $perfschema_view : array();
?>
<div class="card" data-perfschema-plan>
	<?php if ( array() === $perfschema_view['plan'] ) : ?>
		<p><?php esc_html_e( 'Check again to see the plan.', 'performant-schema-markup' ); ?></p>
	<?php else : ?>
		<?php foreach ( array( 'organization', 'article', 'product' ) as $perfschema_kind ) : ?>
			<p data-perfschema-plan-kind="<?php echo esc_attr( $perfschema_kind ); ?>">
				<strong><?php echo esc_html( Rules::KINDS[ $perfschema_kind ]['name'] ?? $perfschema_kind ); ?>:</strong>
				<?php echo esc_html( Plan::line( $perfschema_kind ) ); ?>
				<?php $perfschema_left = Plan::left_out_line( $perfschema_kind ); ?>
				<?php if ( null !== $perfschema_left ) : ?>
					<br><?php echo esc_html( $perfschema_left ); ?>
				<?php endif; ?>
			</p>
		<?php endforeach; ?>
		<p><button type="button" class="button button-primary" data-perfschema-route="/enable"><?php esc_html_e( 'Switch on', 'performant-schema-markup' ); ?></button></p>
	<?php endif; ?>
</div>
