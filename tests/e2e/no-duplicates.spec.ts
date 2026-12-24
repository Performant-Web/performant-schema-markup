import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, testsCli, wpCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { finishCheck, forgetRun, installLab, ldItems, removeLab, samplePages, setLab, STUB_SETS, switchOn } from './utils/lab';

// Never two of a kind where one is ours (SPEC §6.1, §12 P1 no-duplicates), after Switch on and after a later
// check, with each lab stub in turn and with none; a duplicate with ours off the sample pages is reported (F4).
test.describe( 'No duplicates', () => {
	test.describe.configure( { timeout: 900_000 } );

	test.beforeAll( () => {
		installLab();
		seedFixture();
		forgetRun();
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfschema_organization' );
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" );'` );
		removeLab();
	} );

	for ( const set of STUB_SETS ) {
		test( `with ${ set.name }`, async ( { page, request } ) => {
			setLab( { stubs: set.stubs, footer_phone: '+1 555 0100', extra_article_post: 0 } );
			forgetRun();
			const samples = samplePages();

			const assertNoDuplicates = async ( when: string ): Promise< void > => {
				for ( const sample of samples ) {
					const items = ldItems( await ( await request.get( sample.path ) ).text() );
					const kinds = new Set( items.flatMap( ( entry ) => entry.types ) );
					for ( const kind of kinds ) {
						const ofKind = items.filter( ( entry ) => entry.types.includes( kind ) );
						if ( ofKind.some( ( entry ) => entry.ours ) ) {
							expect( ofKind.length, `${ kind } items on ${ sample.label } ${ when }, ${ set.name }` ).toBe( 1 );
						}
					}
					if ( set.stubs.includes( 'theme' ) && sample.label === 'newest post' ) {
						expect( items.filter( ( entry ) => entry.ours && entry.types.includes( 'Article' ) ), `no Article of ours on ${ sample.label } ${ when }` ).toHaveLength( 0 );
					}
				}
			};

			await finishCheck( page );
			await switchOn( page );
			await assertNoDuplicates( 'after Switch on' );
			await finishCheck( page );
			await switchOn( page );
			await assertNoDuplicates( 'after a later check' );
		} );
	}

	test( 'a duplicate with ours off the sample pages is reported with Stop adding ours', async ( { page } ) => {
		setLab( { stubs: [], footer_phone: '+1 555 0100' } );
		forgetRun();
		const newestId = samplePages()[ 1 ].id;
		const rows = JSON.parse( wpCli( 'post list --post_type=post --post_status=publish --posts_per_page=-1 --fields=ID,post_title --format=json' ) ) as { ID: number; post_title: string }[];
		const other = rows.find( ( row ) => row.ID !== newestId )!;
		await finishCheck( page );
		await switchOn( page );
		setLab( { extra_article_post: other.ID } );
		await finishCheck( page );
		runDueCron();
		const row = page.locator( '[data-perfschema-row]', { hasText: other.post_title } ).first();
		await expect( row ).toBeVisible();
		await row.click();
		await expect( page.getByRole( 'button', { name: 'Stop adding ours' } ).first() ).toBeVisible();
	} );
} );
