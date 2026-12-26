<?php
/**
 * One row of the Pages tab, opened with <details> (SPEC §8 F7). Everything read from a page is escaped (§13).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_row A Pages row.
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;

defined( 'ABSPATH' ) || exit;

$perfschema_row = isset( $perfschema_row ) && is_array( $perfschema_row ) ? $perfschema_row : array();

$perfschema_detail  = (array) $perfschema_row['detail'];
$perfschema_failure = Screen::failure( $perfschema_row );
$perfschema_link    = array(
	'target' => '_blank',
	'rel'    => 'noopener noreferrer',
);
?>
<tr data-perfschema-row data-status="<?php echo esc_attr( (string) $perfschema_row['status'] ); ?>">
	<td>
		<details>
			<summary style="min-height:24px;padding-block:4px"><strong><?php echo esc_html( Screen::title( $perfschema_row ) ); ?></strong></summary>
			<div data-perfschema-detail>
				<?php foreach ( (array) ( $perfschema_detail['items'] ?? array() ) as $perfschema_item ) : ?>
					<p>
						<?php echo esc_html( implode( ', ', array_map( 'strval', (array) ( $perfschema_item['types'] ?? array() ) ) ) ); ?>
						&mdash; <?php echo esc_html( Rules::SOURCES[ (string) ( $perfschema_item['source'] ?? '' ) ] ?? Rules::SOURCES['other'] ); ?>
						<?php if ( ! empty( $perfschema_item['properties'] ) ) : ?>
							<br><code><?php echo esc_html( implode( ', ', array_map( 'strval', (array) $perfschema_item['properties'] ) ) ); ?></code>
						<?php endif; ?>
					</p>
				<?php endforeach; ?>

				<?php if ( ! empty( $perfschema_detail['findings'] ) ) : ?>
					<ul data-perfschema-findings>
						<?php foreach ( (array) $perfschema_detail['findings'] as $perfschema_finding ) : ?>
							<li>
								<?php echo esc_html( (string) ( $perfschema_finding['message'] ?? '' ) ); ?>
								<?php if ( ! empty( $perfschema_finding['fix'] ) ) : ?>
									<br><em><?php echo esc_html( (string) $perfschema_finding['fix'] ); ?></em>
								<?php endif; ?>
								<?php
								$perfschema_body = null;
								if ( 'not_shown_ours' === ( $perfschema_finding['code'] ?? '' ) && 'social' !== ( $perfschema_finding['kind'] ?? '' ) ) { // The social kind's left-out list comes with its printing (F8).
									$perfschema_label = __( 'Leave it out', 'performant-schema-markup' );
									$perfschema_body  = array(
										'leave_it_out' => array(
											'kind'     => (string) ( $perfschema_finding['kind'] ?? '' ),
											'property' => (string) ( $perfschema_finding['property'] ?? '' ),
										),
									);
								} elseif ( 'duplicate' === ( $perfschema_finding['code'] ?? '' ) && 'stop_adding_ours' === ( $perfschema_finding['action'] ?? '' ) ) {
									$perfschema_label = __( 'Stop adding ours', 'performant-schema-markup' );
									$perfschema_body  = array( 'stop_adding_ours' => (string) ( $perfschema_finding['kind'] ?? '' ) );
								}
								?>
								<?php if ( null !== $perfschema_body ) : ?>
									<button type="button" class="button button-small" data-perfschema-settings="<?php echo esc_attr( (string) wp_json_encode( $perfschema_body ) ); ?>"><?php echo esc_html( $perfschema_label ); ?></button>
								<?php endif; ?>
								<?php if ( ! empty( $perfschema_finding['learn_more'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $perfschema_finding['learn_more'] ); ?>" target="<?php echo esc_attr( $perfschema_link['target'] ); ?>" rel="<?php echo esc_attr( $perfschema_link['rel'] ); ?>" style="text-decoration:underline"><?php esc_html_e( 'Learn more', 'performant-schema-markup' ); ?></a>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( ! empty( $perfschema_detail['not_checked'] ) ) : ?>
					<p>
						<?php
						/* translators: %s: schema.org types. */
						echo esc_html( sprintf( __( 'Not checked: %s', 'performant-schema-markup' ), implode( ', ', array_map( 'strval', (array) $perfschema_detail['not_checked'] ) ) ) );
						?>
					</p>
				<?php endif; ?>

				<?php foreach ( (array) ( $perfschema_detail['notes'] ?? array() ) as $perfschema_note ) : ?>
					<?php if ( '' !== Screen::note( (string) $perfschema_note ) ) : ?>
						<p><?php echo esc_html( Screen::note( (string) $perfschema_note ) ); ?></p>
					<?php endif; ?>
				<?php endforeach; ?>

				<p>
					<button type="button" class="button" data-perfschema-check-again="<?php echo esc_attr( (string) $perfschema_row['url'] ); ?>"><?php esc_html_e( 'Check again', 'performant-schema-markup' ); ?></button>
					<button type="button" class="button" data-perfschema-copy="<?php echo esc_attr( (string) $perfschema_row['url'] ); ?>"><?php esc_html_e( 'Copy page address', 'performant-schema-markup' ); ?></button>
					<a href="<?php echo esc_url( Screen::RICH ); ?>" target="_blank" rel="noopener noreferrer" data-perfschema-rich><?php esc_html_e( "Test in Google's Rich Results Test", 'performant-schema-markup' ); ?></a>
				</p>
			</div>
		</details>
		<span data-perfschema-url><?php echo esc_html( (string) $perfschema_row['url'] ); ?></span>
		<?php if ( 1 === (int) $perfschema_row['stale'] ) : ?>
			<br><em><?php esc_html_e( 'Changed since the last check', 'performant-schema-markup' ); ?></em>
		<?php endif; ?>
	</td>
	<td>
		<?php echo esc_html( Screen::status_name( (string) $perfschema_row['status'] ) ); ?>
		<?php if ( '' !== $perfschema_failure ) : ?>
			<br><span data-perfschema-failure><?php echo esc_html( $perfschema_failure ); ?></span>
			<?php if ( empty( $perfschema_detail['failed']['code'] ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>" style="text-decoration:underline"><?php esc_html_e( 'Site Health → Status → loopback requests', 'performant-schema-markup' ); ?></a>
			<?php endif; ?>
		<?php endif; ?>
	</td>
	<td><?php echo esc_html( implode( ', ', Screen::kinds( $perfschema_row ) ) ); ?></td>
	<td><?php echo (int) $perfschema_row['errors']; ?></td>
	<td><?php echo (int) $perfschema_row['warnings']; ?></td>
	<td>
		<?php
		$perfschema_checked = empty( $perfschema_row['checked'] ) ? false : strtotime( $perfschema_row['checked'] . ' UTC' );
		echo esc_html( $perfschema_checked ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $perfschema_checked ) : '—' );
		?>
	</td>
</tr>
