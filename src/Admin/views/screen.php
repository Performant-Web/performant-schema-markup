<?php
/**
 * The screen: header, rules' date, Check now and progress, then the tabs and the foot (SPEC §8 F7).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_view Screen::view().
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Status;

defined( 'ABSPATH' ) || exit;

$perfschema_view = isset( $perfschema_view ) && is_array( $perfschema_view ) ? $perfschema_view : array();

$perfschema_header   = $perfschema_view['header'];
$perfschema_progress = $perfschema_view['progress'];
$perfschema_running  = ! empty( $perfschema_progress['running'] );
$perfschema_action   = (string) ( $perfschema_header['action'] ?? '' );
$perfschema_body     = '' === $perfschema_action ? null : array( $perfschema_action => true );
if ( 'stop_adding_ours' === $perfschema_action ) {
	$perfschema_duplicate = Status::duplicate_ours();
	$perfschema_body      = null === $perfschema_duplicate ? null : array( 'stop_adding_ours' => $perfschema_duplicate['kind'] );
}
$perfschema_labels = array(
	'stop_adding_ours' => __( 'Stop adding ours', 'performant-schema-markup' ),
	'keep_off'         => __( 'Keep it off', 'performant-schema-markup' ),
	'ok'               => __( 'OK', 'performant-schema-markup' ),
);
?>
<div class="wrap" id="perfschema-screen">
	<h1><?php esc_html_e( 'Schema Markup', 'performant-schema-markup' ); ?></h1>

	<div class="<?php echo esc_attr( Screen::notice_class( (string) $perfschema_header['colour'] ) ); ?>" data-perfschema-header data-colour="<?php echo esc_attr( (string) $perfschema_header['colour'] ); ?>">
		<p>
			<span data-perfschema-header-text><?php echo esc_html( (string) $perfschema_header['text'] ); ?></span>
			<?php if ( ! empty( $perfschema_header['link'] ) ) : ?>
				<a href="<?php echo esc_url( (string) $perfschema_header['link'] ); ?>"><?php esc_html_e( 'Show these pages', 'performant-schema-markup' ); ?></a>
			<?php endif; ?>
			<?php if ( null !== $perfschema_body && isset( $perfschema_labels[ $perfschema_action ] ) ) : ?>
				<button type="button" class="button" data-perfschema-settings="<?php echo esc_attr( (string) wp_json_encode( $perfschema_body ) ); ?>"><?php echo esc_html( $perfschema_labels[ $perfschema_action ] ); ?></button>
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

	<nav class="nav-tab-wrapper">
		<a href="<?php echo esc_url( Screen::url() ); ?>" class="nav-tab<?php echo 'pages' === $perfschema_view['tab'] ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Pages', 'performant-schema-markup' ); ?></a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', Screen::url() ) ); ?>" class="nav-tab<?php echo 'settings' === $perfschema_view['tab'] ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'performant-schema-markup' ); ?></a>
	</nav>

	<?php
	if ( 'settings' === $perfschema_view['tab'] ) {
		include __DIR__ . '/settings.php';
	} else {
		if ( empty( $perfschema_view['settings']['enabled'] ) ) {
			include __DIR__ . '/plan.php';
		}
		if ( $perfschema_view['ran'] ) {
			include __DIR__ . '/pages.php';
		}
	}
	?>

	<p class="perfschema-foot">
		<label>
			<input type="checkbox" data-perfschema-keep-data<?php checked( 1, (int) get_option( 'perfschema_keep_data', 0 ) ); ?>>
			<?php esc_html_e( 'Keep data when the plugin is deleted', 'performant-schema-markup' ); ?>
		</label>
	</p>

	<h2><?php esc_html_e( 'Diagnostics', 'performant-schema-markup' ); ?></h2>
	<p><?php esc_html_e( 'Paste this when you ask for help. It holds no addresses of your pages and none of your organisation details.', 'performant-schema-markup' ); ?></p>
	<p>
		<textarea readonly rows="12" class="large-text code" aria-label="<?php esc_attr_e( 'Diagnostics', 'performant-schema-markup' ); ?>" data-perfschema-diagnostics><?php echo esc_textarea( (string) ( $perfschema_view['diagnostics'] ?? '' ) ); ?></textarea>
	</p>
	<p>
		<button type="button" class="button" data-perfschema-copy-diagnostics hidden><?php esc_html_e( 'Copy', 'performant-schema-markup' ); ?></button>
		<span data-perfschema-copy-note role="status"></span>
	</p>
</div>
