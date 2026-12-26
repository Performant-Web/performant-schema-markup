<?php
/**
 * Schema lab theme template: singular views show the trail (when the lab's `trail` is set), title, author, image and content.
 *
 * @package Performant\SchemaMarkup
 */

// Without the loader the setting function is gone; the theme must still render, not fatal.
$schemalab_setting = static function ( string $key, $fallback = null ) {
	return function_exists( 'schemalab_setting' ) ? schemalab_setting( $key, $fallback ) : $fallback;
};

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php $schemalab_trail = function_exists( 'schemalab_trail' ) ? schemalab_trail() : array(); ?>
<?php if ( array() !== $schemalab_trail ) : ?>
	<nav aria-label="Breadcrumb">
	<?php foreach ( $schemalab_trail as $schemalab_index => $schemalab_crumb ) : ?>
		<?php echo esc_html( $schemalab_index ? ' › ' : '' ); ?>
		<?php if ( '' !== $schemalab_crumb['url'] ) : ?>
			<a href="<?php echo esc_url( $schemalab_crumb['url'] ); ?>"><?php echo esc_html( $schemalab_crumb['name'] ); ?></a>
		<?php else : ?>
			<span><?php echo esc_html( $schemalab_crumb['name'] ); ?></span>
		<?php endif; ?>
	<?php endforeach; ?>
	</nav>
<?php endif; ?>
<main>
<?php if ( is_404() ) : ?>
	<h1>Page not found</h1>
<?php elseif ( is_singular() && have_posts() ) : ?>
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article>
			<h1><?php the_title(); ?></h1>
			<?php if ( ! $schemalab_setting( 'hide_author', false ) ) : ?>
				<p class="byline"><?php the_author(); ?></p>
			<?php endif; ?>
			<?php if ( ! $schemalab_setting( 'hide_image', false ) && has_post_thumbnail() ) : ?>
				<?php the_post_thumbnail( 'large' ); ?>
			<?php endif; ?>
			<div class="entry"><?php the_content(); ?></div>
		</article>
	<?php endwhile; ?>
<?php elseif ( have_posts() ) : ?>
	<ul>
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<li><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></li>
	<?php endwhile; ?>
	</ul>
<?php endif; ?>
</main>
<footer>
<?php if ( '' !== (string) $schemalab_setting( 'footer_phone', '' ) ) : ?>
	<p class="phone"><?php echo esc_html( (string) $schemalab_setting( 'footer_phone', '' ) ); ?></p>
<?php endif; ?>
<?php if ( '' !== (string) $schemalab_setting( 'footer_text', '' ) ) : ?>
	<p class="footer-text"><?php echo esc_html( (string) $schemalab_setting( 'footer_text', '' ) ); ?></p>
<?php endif; ?>
</footer>
<?php wp_footer(); ?>
</body>
</html>
