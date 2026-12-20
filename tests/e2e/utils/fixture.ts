import { testsCli } from './debug-log';

/** Seed the product fixture site (SPEC §12) through WP-CLI: tests/fixtures/schema/seed.php. Repeatable. */
export function seedFixture(): void {
	testsCli( 'wp eval-file wp-content/plugins/performant-schema-markup/tests/fixtures/schema/seed.php' );
}
