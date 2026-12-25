import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, freshStart, hasType, installLab, isOurs, ldBlocks, ldItems, removeLab, samplePages, setLab, shownPage, STUB_SETS, switchOn } from './utils/lab';

// SPEC §12 P1, Must never 1 (§6.1): after Switch on and after a later finished check run, with each lab
// stub in turn and with none, no sample page has two items of one kind where one is ours; the theme stub's
// kind is left off; a duplicate with ours off the sample pages is reported with "Stop adding ours" (F4).
const PHONE = '+1 555 0100';

/** Each kind on a page that has an item of ours, with how many items of that kind the page has. */
async function kindsWithOurs( request: any, url: string ): Promise< Record< string, number > > {
	const items = ldItems( ldBlocks( await ( await request.get( url ) ).text() ) ).map( ( entry ) => entry.item );
	const counts: Record< string, number > = {};
	for ( const kind of new Set( items.filter( isOurs ).flatMap( ( item ) => [ item[ '@type' ] ].flat().map( String ) ) ) ) {
		counts[ kind ] = items.filter( ( item ) => hasType( item, kind ) ).length;
	}
	return counts;
}

test.describe( 'No duplicates', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		installLab();
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
	} );

	for ( const set of STUB_SETS ) {
		test( `with ${ set.name }, after Switch on and after a later check`, async ( { request } ) => {
			setLab( { stubs: set.stubs, footer_phone: PHONE, extra_article_post: 0 } );
			freshStart( PHONE );
			checkAll();
			switchOn();
			for ( const when of [ 'after Switch on', 'after a later check' ] ) {
				if ( when !== 'after Switch on' ) {
					checkAll();
				}
				let oursSeen = 0;
				for ( const sample of samplePages() ) {
					const counts = await kindsWithOurs( request, sample.url );
					oursSeen += Object.keys( counts ).length;
					for ( const [ kind, count ] of Object.entries( counts ) ) {
						expect( count, `${ kind } items on ${ sample.label } ${ when }, ${ set.name }` ).toBe( 1 );
					}
					if ( set.stubs.includes( 'theme' ) && sample.label === 'newest post' ) {
						expect( counts.Article, `no Article of ours on ${ sample.label } ${ when }` ).toBeUndefined();
					}
				}
				// With no stub, something of ours is printed, or the counts above prove nothing. With the
				// Yoast SEO or Rank Math stub, ours completes their items instead (F5), so none may be ours.
				if ( set.stubs.length === 0 ) {
					expect( oursSeen, `items of ours on the sample pages ${ when }, ${ set.name }` ).toBeGreaterThan( 0 );
				}
			}
		} );
	}

	test( 'a duplicate with ours on a page that is not a sample page is reported with Stop adding ours', async ( { request } ) => {
		setLab( { stubs: [], footer_phone: PHONE, extra_article_post: 0 } );
		freshStart( PHONE );
		checkAll();
		switchOn();
		const newestId = samplePages()[ 1 ].id;
		const rows = JSON.parse( wpCli( 'post list --post_type=post --post_status=publish --posts_per_page=-1 --fields=ID,url --format=json' ) ) as { ID: number; url: string }[];
		let other: { ID: number; url: string } | undefined;
		for ( const row of rows.filter( ( candidate ) => candidate.ID !== newestId ) ) {
			if ( ( await kindsWithOurs( request, row.url ) ).Article ) {
				other = row;
				break;
			}
		}
		expect( other, 'an older post with an Article of ours' ).toBeTruthy();
		setLab( { extra_article_post: other!.ID } );
		try {
			expect( ( await kindsWithOurs( request, other!.url ) ).Article, 'the lab prints its extra Article' ).toBe( 2 );
			// Changing the lab's option does not make the page stale, so check that page itself (F3), through
			// Runner: `wp performant-schema check --url` prints findings and warns on an array property (#134).
			testsCli( `wp eval 'Performant\\SchemaMarkup\\Check\\Runner::single( "${ other!.url }" );'` );
			const findings = shownPage( other!.url ).findings;
			const duplicate = findings.find( ( finding ) => finding.code === 'duplicate' && finding.kind === 'article' );
			expect( duplicate, `a duplicate finding for Article in ${ JSON.stringify( findings ) }` ).toBeTruthy();
			expect( duplicate.action ).toBe( 'stop_adding_ours' );
		} finally {
			setLab( { extra_article_post: 0 } );
		}
	} );
} );

