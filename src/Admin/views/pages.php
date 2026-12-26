<?php
/**
 * The Pages tab: filters, "Check a page", the list and its page links (SPEC §8 F7).
 *
 * @package Performant\SchemaMarkup
 *
 * @var array<string,mixed> $perfschema_view Screen::view().
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Pages;

defined( 'ABSPATH' ) || exit;

$perfschema_view = isset( $perfschema_view ) && is_array( $perfschema_view ) ? $perfschema_view : array();

$perfschema_filter = $perfschema_view['filter'];
$perfschema_counts = $perfschema_view['counts'];
$perfschema_list   = $perfschema_view['list'];
$perfschema_choice = '' !== $perfschema_filter['object_type'] ? $perfschema_filter['object_type'] : $perfschema_filter['post_type']; // The post-type select's value: a post type, or `term` for Archives.
$perfschema_pages  = (int) ceil( $perfschema_list['count'] / Pages::PER_PAGE );
?>
<ul class="subsubsub">
	<li><a href="<?php echo esc_url( Screen::url( array( '', $perfschema_choice ) ) ); ?>"<?php echo '' === $perfschema_filter['status'] ? ' class="current" aria-current="page"' : ''; ?>>
		<?php
		/* translators: %d: number of pages. */
		echo esc_html( sprintf( __( 'All (%d)', 'performant-schema-markup' ), array_sum( $perfschema_counts ) ) );
		?>
	</a></li>
	<?php foreach ( Pages::STATUSES as $perfschema_status ) : ?>
		<?php
		if ( empty( $perfschema_counts[ $perfschema_status ] ) ) {
			continue;
		}
		?>
		<li>| <a href="<?php echo esc_url( Screen::url( array( $perfschema_status, $perfschema_choice ) ) ); ?>"<?php echo $perfschema_status === $perfschema_filter['status'] ? ' class="current" aria-current="page"' : ''; ?>>
			<?php echo esc_html( sprintf( '%1$s (%2$d)', Screen::status_name( $perfschema_status ), (int) $perfschema_counts[ $perfschema_status ] ) ); ?>
		</a></li>
	<?php endforeach; ?>
</ul>

<form method="get" class="tablenav top">
	<input type="hidden" name="page" value="<?php echo esc_attr( Screen::SLUG ); ?>">
	<?php if ( '' !== $perfschema_filter['status'] ) : ?>
		<input type="hidden" name="status" value="<?php echo esc_attr( $perfschema_filter['status'] ); ?>">
	<?php endif; ?>
	<label for="perfschema-post-type" class="screen-reader-text"><?php esc_html_e( 'Post type', 'performant-schema-markup' ); ?></label>
	<select id="perfschema-post-type" name="post_type">
		<option value=""><?php esc_html_e( 'All post types', 'performant-schema-markup' ); ?></option>
		<?php foreach ( $perfschema_view['types'] as $perfschema_type => $perfschema_label ) : ?>
			<option value="<?php echo esc_attr( $perfschema_type ); ?>"<?php selected( $perfschema_type, $perfschema_filter['post_type'] ); ?>><?php echo esc_html( $perfschema_label ); ?></option>
		<?php endforeach; ?>
		<?php if ( ! empty( $perfschema_view['archives'] ) ) : ?>
			<option value="term"<?php selected( 'term', $perfschema_choice ); ?>><?php esc_html_e( 'Archives', 'performant-schema-markup' ); ?></option>
		<?php endif; ?>
	</select>
	<button type="submit" class="button"><?php esc_html_e( 'Filter', 'performant-schema-markup' ); ?></button>
</form>

<p>
	<label for="perfschema-check-page"><?php esc_html_e( 'Check a page', 'performant-schema-markup' ); ?></label>
	<input type="url" id="perfschema-check-page" class="regular-text" data-perfschema-page-url placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
	<button type="button" class="button" data-perfschema-check-page><?php esc_html_e( 'Check this page', 'performant-schema-markup' ); ?></button>
</p>

<?php if ( array() === $perfschema_list['rows'] ) : ?>
	<p data-perfschema-empty><?php 'term' === $perfschema_filter['object_type'] ? esc_html_e( 'No archive pages to check.', 'performant-schema-markup' ) : esc_html_e( 'No pages with this status.', 'performant-schema-markup' ); ?></p>
<?php else : ?>
	<div style="overflow-x:auto"><?php // The table is wider than a phone; it scrolls in this box, not the whole screen. ?>
	<table class="widefat striped" data-perfschema-pages>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Page', 'performant-schema-markup' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'performant-schema-markup' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Kinds found', 'performant-schema-markup' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Errors', 'performant-schema-markup' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Warnings', 'performant-schema-markup' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last checked', 'performant-schema-markup' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $perfschema_list['rows'] as $perfschema_row ) {
				include __DIR__ . '/row.php';
			}
			?>
		</tbody>
	</table>
	</div>
<?php endif; ?>

<?php if ( $perfschema_pages > 1 ) : ?>
	<div class="tablenav bottom"><div class="tablenav-pages">
		<?php
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', Screen::url( array( $perfschema_filter['status'], $perfschema_choice ) ) ),
					'format'  => '',
					'current' => $perfschema_filter['page'],
					'total'   => $perfschema_pages,
				)
			)
		);
		?>
	</div></div>
<?php endif; ?>
