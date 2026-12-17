/**
 * Import our custom test fixtures.
 */
import { test, expect } from '../aql-fixtures';

/**
 * Internal dependencies.
 */
import { insertAQL } from '../utils';

const HEADING = 'Heading inside the query';

/**
 * Build the markup for an AQL block with a heading above the post template.
 *
 * @param query The query values to merge over the defaults.
 */
const getAQLMarkup = ( query = {} ) => {
	const attributes = {
		queryId: 1,
		query: {
			perPage: 3,
			pages: 0,
			offset: 0,
			postType: 'post',
			order: 'desc',
			orderBy: 'date',
			author: '',
			search: '',
			exclude: [],
			sticky: '',
			inherit: false,
			...query,
		},
		namespace: 'advanced-query-loop',
	};
	return `<!-- wp:query ${ JSON.stringify( attributes ) } -->
<div class="wp-block-query"><!-- wp:heading -->
<h2 class="wp-block-heading">${ HEADING }</h2>
<!-- /wp:heading -->
<!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div>
<!-- /wp:query -->`;
};

/**
 * Create a published page and return its URL.
 *
 * @param page    The Playwright page, on an editor screen.
 * @param content The page content.
 */
const createPage = async ( page, content ) =>
	await page.evaluate( async ( pageContent ) => {
		const { link } = await ( window as any ).wp.apiFetch( {
			path: '/wp/v2/pages',
			method: 'POST',
			data: {
				title: 'Hide if empty',
				status: 'publish',
				content: pageContent,
			},
		} );
		return link;
	}, content );

test.describe( 'Hide if Empty', () => {
	test.beforeEach( async ( { page, editor, playground, admin } ) => {
		await playground.init( { page, editor } );
		await admin.visitAdminPage( 'post-new.php' );

		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
			fullscreenMode: false,
		} );
	} );

	test.afterEach( async ( { playground } ) => {
		await playground.cleanUp();
	} );

	test( 'toggle stores the attribute and Reset all clears it', async ( {
		page,
		editor,
	} ) => {
		await insertAQL( { editor, page } );

		const options = page.getByRole( 'button', {
			name: 'AQL: Advanced options',
		} );
		await options.click();
		await page
			.getByRole( 'menuitemcheckbox', { name: 'Hide if Empty' } )
			.click();
		await page.keyboard.press( 'Escape' );

		await page
			.getByRole( 'checkbox', { name: 'Hide block if empty' } )
			.click();
		let blocks = await editor.getBlocks();
		expect( blocks[ 0 ].attributes.query.hide_if_empty ).toEqual( true );

		await options.click();
		await page.getByRole( 'menuitem', { name: 'Reset all' } ).click();
		blocks = await editor.getBlocks();
		expect( blocks[ 0 ].attributes.query.hide_if_empty ).toBeUndefined();
	} );

	test( 'control is available when allowedControls is missing', async ( {
		page,
		editor,
	} ) => {
		await page.evaluate( () => {
			delete ( window as any ).aql.allowedControls;
		} );
		await insertAQL( { editor, page } );

		await page
			.getByRole( 'button', { name: 'AQL: Advanced options' } )
			.click();
		await expect(
			page.getByRole( 'menuitemcheckbox', { name: 'Hide if Empty' } )
		).toBeVisible();
	} );

	test( 'hides the whole block when there are no results', async ( {
		page,
	} ) => {
		const url = await createPage(
			page,
			getAQLMarkup( { search: 'zzznomatch', hide_if_empty: true } )
		);

		await page.goto( url );
		await expect( page.locator( 'body.page' ) ).toBeVisible();
		await expect( page.getByText( HEADING ) ).toHaveCount( 0 );
	} );

	test( 'stays hidden when served from the cache', async ( { page } ) => {
		const url = await createPage(
			page,
			getAQLMarkup( {
				search: 'zzznomatch',
				hide_if_empty: true,
				enable_caching: true,
			} )
		);

		// The first visit primes the cache.
		for ( let visit = 0; visit < 2; visit++ ) {
			await page.goto( url );
			await expect( page.locator( 'body.page' ) ).toBeVisible();
			await expect( page.getByText( HEADING ) ).toHaveCount( 0 );
		}
	} );

	test( 'keeps an empty block when the toggle is off', async ( { page } ) => {
		const url = await createPage(
			page,
			getAQLMarkup( { search: 'zzznomatch' } )
		);

		await page.goto( url );
		await expect( page.getByText( HEADING ) ).toBeVisible();
	} );

	test( 'keeps a block with results, including on an out-of-range page', async ( {
		page,
	} ) => {
		const url = await createPage(
			page,
			getAQLMarkup( { hide_if_empty: true } )
		);

		await page.goto( url );
		await expect( page.getByText( HEADING ) ).toBeVisible();
		await expect(
			page.locator( '.wp-block-post-template li' )
		).toHaveCount( 3 );

		const outOfRange = new URL( url );
		outOfRange.searchParams.set( 'query-1-page', '99' );
		await page.goto( outOfRange.toString() );
		await expect( page.getByText( HEADING ) ).toBeVisible();
	} );

	test( 'hides an inherited query only when the search is empty', async ( {
		page,
	} ) => {
		await page.evaluate( async ( content ) => {
			const { apiFetch } = ( window as any ).wp;
			const [ theme ] = await apiFetch( {
				path: '/wp/v2/themes?status=active',
			} );
			await apiFetch( {
				path: `/wp/v2/templates/${ theme.stylesheet }//search`,
				method: 'POST',
				data: { content },
			} );
		}, getAQLMarkup( { inherit: true, hide_if_empty: true } ) );

		await page.goto( '/?s=zzznomatch' );
		await expect( page.locator( 'body.search' ) ).toHaveCount( 1 );
		await expect( page.getByText( HEADING ) ).toHaveCount( 0 );

		await page.goto( '/?s=Test' );
		await expect( page.getByText( HEADING ) ).toBeVisible();
	} );
} );
