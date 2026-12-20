<?php
/**
 * The screen: header, rules' date, Check now and progress, then the Pages tab (SPEC §8 F7).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_view Screen::view().
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;

defined( 'ABSPATH' ) || exit;

$perfschema_view = isset( $perfschema_view ) && is_array( $perfschema_view ) ? $perfschema_view : array();

$perfschema_header   = $perfschema_view['header'];
$perfschema_progress = $perfschema_view['progress'];
$perfschema_running  = ! empty( $perfschema_progress['running'] );
?>
<div class="wrap" id="perfschema-screen">
	<h1><?php esc_html_e( 'Schema Markup', 'performant-schema-markup' ); ?></h1>

	<div class="<?php echo esc_attr( Screen::notice_class( (string) $perfschema_header['colour'] ) ); ?>" data-perfschema-header data-colour="<?php echo esc_attr( (string) $perfschema_header['colour'] ); ?>">
		<p>
			<span data-perfschema-header-text><?php echo esc_html( (string) $perfschema_header['text'] ); ?></span>
			<?php if ( ! empty( $perfschema_header['link'] ) ) : ?>
				<a href="<?php echo esc_url( (string) $perfschema_header['link'] ); ?>"><?php esc_html_e( 'Show these pages', 'performant-schema-markup' ); ?></a>
			<?php endif; ?>
		</p>
	</div>

	<div data-perfschema-notice hidden class="notice notice-error inline"><p></p></div>

	<p data-perfschema-rules-date>
		<?php
		/* translators: %s: the date the rules were read. */
		echo esc_html( sprintf( __( "Checked against Google's published requirements as read on %s.", 'performant-schema-markup' ), (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( Rules::DATE . ' 12:00:00 UTC' ) ) ) );
		?>
	</p>

	<p>
		<button type="button" class="button button-primary" data-perfschema-check<?php disabled( $perfschema_running ); ?>><?php esc_html_e( 'Check now', 'performant-schema-markup' ); ?></button>
		<span data-perfschema-progress<?php echo $perfschema_running ? '' : ' hidden'; ?>>
			<span data-perfschema-progress-text>
				<?php
				/* translators: 1: pages checked, 2: pages in the run. */
				echo esc_html( sprintf( __( '%1$d of %2$d pages checked', 'performant-schema-markup' ), (int) $perfschema_progress['done'], (int) $perfschema_progress['of'] ) );
				?>
			</span>
			<button type="button" class="button button-link" data-perfschema-cancel><?php esc_html_e( 'Cancel', 'performant-schema-markup' ); ?></button>
		</span>
	</p>
	<p data-perfschema-progress-line hidden></p>

	<?php
	if ( $perfschema_view['ran'] ) {
		include __DIR__ . '/pages.php';
	}
	?>
</div>
