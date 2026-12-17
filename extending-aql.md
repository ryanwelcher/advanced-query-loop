## Extending AQL

Since version 1.5, AQL is now completely extendable. Using the SlotFills and filter outlined below, you can add any custom control you may need! The code below can be seen in my [advanced-query-loop-extension plugin here](https://github.com/ryanwelcher/advanced-query-loop-extension)

#### SlotFills

There are two SlotFills available to extend the UI of AQL that are exposed based on the value of the `Inherit query from template` setting of the block.

The purpose of having two options is to be able to customize when a UI element is added. There may be cases that a particular control doesn't make sense to be shown when the query is being inherited.
For example, a control that makes changes to the content types being displayed may not make sense when used in an archive template and so that control would only be added using the `<AQLControls` SlotFill so that it doesn't appear when `Inherit query from template` is enabled.

-   AQLControls
-   AQLControlsInheritedQuery

Both SlotFills are passed all `props` from the main block and are available on the `window.aql` object for use. Built-in AQL controls now live in their own grouped panels (AQL: Post, AQL: Taxonomy, AQL: Meta, AQL: Date, AQL: Order by, AQL: Performance, and AQL: Advanced). When `Inherit query from template` is disabled, fills registered via `AQLControls` (and the legacy `AQLLegacyControls`) render in a separate, trailing "AQL: Extensions" panel; this panel is only rendered when at least one fill is registered, so it stays hidden until an extension adds one. When `Inherit query from template` is enabled, fills registered via `AQLControlsInheritedQuery` render in the same trailing "AQL: Extensions" panel, likewise only when at least one fill is registered, and the "AQL: Order by" panel offers only the primary order and direction — multi-property ordering (the meta sort key and the secondary sort) applies to non-inherited queries only, since inherited queries do not run the AQL query generator on the frontend.

##### Available props

In addition to the standard block props (`attributes`, `setAttributes`, `clientId`, etc.), every component receives an enriched `context` object with the following values:

| Property | Type | Description |
|---|---|---|
| `context.currentPostId` | `number` | The ID of the post or page currently open in the editor. Returns `0` when editing a template. |
| `context.currentPostType` | `string` | The post type of the currently edited entity, e.g. `'post'`, `'page'`, or `'wp_template'`. |

Any other context values that `core/query` already receives from its parent are also preserved.

```js
const MyControl = ( { attributes, setAttributes, context } ) => {
	const { currentPostId, currentPostType } = context;
	// currentPostId: e.g. 42
	// currentPostType: e.g. 'post'
};
```

The example below adds a new control to only show content from the currently logged in user regardless of the status of `Inherit query from template`.

```js
const { AQLControls, AQLControlsInheritedQuery } = window.aql;
import { registerPlugin } from '@wordpress/plugins';
import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const LoggedInUserControl = ( { attributes, setAttributes, context } ) => {
	const { query: { authorContent = false } = {} } = attributes;
	const { currentPostId, currentPostType } = context;
	return (
		<>
			<ToggleControl
				label={ __( 'Show content for logged in user only' ) }
				checked={ authorContent === true }
				onChange={ () => {
					setAttributes( {
						query: {
							...attributes.query,
							authorContent: ! authorContent,
						},
					} );
				} }
			/>
		</>
	);
};

registerPlugin( 'aql-extension', {
	render: () => {
		return (
			<>
				<AQLControls>
					{ ( props ) => <LoggedInUserControl { ...props } /> }
				</AQLControls>
				<AQLControlsInheritedQuery>
					{ ( props ) => <LoggedInUserControl { ...props } /> }
				</AQLControlsInheritedQuery>
			</>
		);
	},
} );
```

#### Filters

Once the control is in place and saving, you will need to use that new query variable to modify the underlying `WP_Query` instance via the `aql_query_vars` filter.

The filter provides three parameters:

-   `$query_args` Arguments to be passed to WP_Query.
-   `$block_query` The query attribute retrieved from the block.
-   `$inherited` Whether the query is being inherited.

As of version 6.0.0, when `$inherited` is `true` the `$query_args` array contains the fully processed AQL parameters (meta queries, tax queries, date queries, ordering, and so on) layered onto the inherited main-query vars — previously only the block's `posts_per_page`, `order`, and `orderby` were applied on top of those inherited vars, so other AQL params (meta/tax/date queries, etc.) were silently ignored on inherited queries. Filters that assumed the smaller set of applied params should check for the keys they care about rather than assuming the array shape. When inheriting, setting the block's Items per page lower than the site's Settings → Reading "posts per page" value can cause deeper archive pages to 404, because WordPress evaluates the main query's pagination before the block runs.

Note also that enabling AQL caching (`enable_caching`) on an inherited query used for a search template creates a separate one-hour transient per unique search string and page combination, since the cache key is derived from the full query vars hash — this can grow the transients table quickly and is best avoided on search templates.

The example code below modifies the query based on the status of the control added above.

```php
/**
 * Add a filter to only show logged-in user content.
 *
 * @param array   $query_args  Arguments to be passed to WP_Query.
 * @param array   $block_query The query attribute retrieved from the block.
 * @param boolean $inherited   Whether the query is being inherited.
 */
function aql_extension_show_current_author_only( $query_args, $block_query, $inherited ) {
	if (
		isset( $block_query['authorContent'] ) &&
		true === filter_var( $block_query['authorContent'], FILTER_VALIDATE_BOOLEAN )
	) {
		$query_args['author'] = get_current_user_id();
	}
	return $query_args;
}

\add_filter( 'aql_query_vars', 'aql_extension_show_current_author_only', 10, 3 );
```

#### Targeting a specific block

Every AQL block has an optional Query identifier control. The value is stored in the `aql_query_id` query variable and is available in the `$block_query` parameter of the `aql_query_vars` filter (and in `$query_args`), making it easy to modify the query for a single block when a site contains multiple AQL blocks.

```php
/**
 * Only modify the query for the block identified as `homepage-featured`.
 *
 * @param array   $query_args  Arguments to be passed to WP_Query.
 * @param array   $block_query The query attribute retrieved from the block.
 * @param boolean $inherited   Whether the query is being inherited.
 */
function aql_extension_target_homepage_featured( $query_args, $block_query, $inherited ) {
	if ( isset( $block_query['aql_query_id'] ) && 'homepage-featured' === $block_query['aql_query_id'] ) {
		$query_args['posts_per_page'] = 3;
	}
	return $query_args;
}

\add_filter( 'aql_query_vars', 'aql_extension_target_homepage_featured', 10, 3 );
```

#### Dynamic placeholders

AQL supports dynamic placeholder tokens in query values, e.g. `{aql:current_post_id}`
in a meta query's value. Tokens are resolved centrally before the query runs, in the
editor preview and on the frontend, so they work in any query param — including params
added by third-party controls.

Built-in placeholders:

| Token | Value |
| --- | --- |
| `current_post_id` | ID of the post being viewed |
| `current_post_parent_id` | Parent ID of the post being viewed |
| `author_id` | Author ID of the post being viewed |
| `user_id` | Logged-in user ID (matches nothing when logged out) |
| `current_term_id` | Term ID on category, tag, and taxonomy archives |
| `current_date` | `YYYY-MM-DD` |
| `current_date_compact` | `YYYYMMDD` (the default ACF date format) |
| `current_datetime` | `YYYY-MM-DD HH:MM:SS` |
| `current_time` | `HH:MM:SS` |
| `current_timestamp` | Unix timestamp |
| `current_year`, `current_month`, `current_day`, `current_hour`, `current_week` | Zero-padded date parts |
| `date_minus_1_month`, `date_minus_3_months`, `date_minus_6_months`, `date_minus_12_months` | `YYYY-MM-DD` in the past |
| `date_plus_1_month`, `date_plus_3_months`, `date_plus_6_months`, `date_plus_12_months` | `YYYY-MM-DD` in the future |

All dates and times use the site timezone. Pair date and time tokens with the
matching meta type (`DATE`, `DATETIME`, `TIME`, or `NUMERIC` for compact dates) in
the meta query builder's advanced mode so comparisons are cast correctly.

Common recipes, each a meta query clause with the token as the value:

- Upcoming events (ACF date, `Ymd`): `event_date` `>=` `{aql:current_date_compact}`, type `NUMERIC`.
- Currently running events (ACF time): `start_time` `<=` `{aql:current_time}` AND `end_time` `>=` `{aql:current_time}`, type `TIME`.
- Posts related to the viewed post via an ACF relationship field: `related_posts` `LIKE` `"{aql:current_post_id}"`, type `CHAR`.
- Posts from the current year: `year_meta` `=` `{aql:current_year}`.

##### Registering a custom placeholder

Two small filters — one resolves the value, one lists it in the editor picker:

```php
// Resolve {aql:todays_special} at query time.
add_filter(
	'aql_resolve_placeholder',
	function ( $resolved, $name, $context ) {
		if ( 'todays_special' === $name ) {
			return get_option( 'todays_special_post_id', '' );
		}
		return $resolved;
	},
	10,
	3
);

// Show it as a suggestion in the editor's Meta Value field.
add_filter(
	'aql_placeholder_list',
	function ( $list ) {
		$list[] = array(
			'name'        => 'todays_special',
			'label'       => __( "Today's Special", 'my-plugin' ),
			'description' => __( 'The post ID of the daily featured item.', 'my-plugin' ),
		);
		return $list;
	}
);
```

Resolution rules: return a string to resolve the token. Return an empty string
when your token currently has no value (like `{aql:user_id}` for a logged-out
visitor). Any meta query clause using it then matches nothing, whatever its
compare or type, and the other clauses keep their AND/OR relation. Return null,
or leave `$resolved` untouched, for names you don't handle. Unknown tokens are
left in the value verbatim.

The `$context` array includes `post_id`, `post_type`, `post_parent_id`, `author_id`,
`user_id`, `term_id`, `is_editor_preview`, `block_query`, and `inherited`.

##### Handling a placeholder in your own code

`aql_resolve_placeholder` can only swap a token for a single string. To turn a
token into something else, such as a list of post IDs, skip the resolver and
handle the token in `aql_query_vars` instead. Placeholders are resolved before
`aql_query_vars` runs, and a token nobody resolves is left verbatim, so your
callback receives `{aql:my_favorites}` exactly as stored.

This example lists a "My Favorites" placeholder in the Meta Value menu, then
replaces the clause that uses it with a `post__in` list read from user meta:

```php
// Show it in the editor's Meta Value menu. There is no resolver for it.
add_filter(
	'aql_placeholder_list',
	function ( $list ) {
		$list[] = array(
			'name'        => 'my_favorites',
			'label'       => __( 'My Favorites', 'my-plugin' ),
			'description' => __( "Posts in the logged-in user's favorites.", 'my-plugin' ),
		);
		return $list;
	}
);

// Replace the clause holding the token with a post__in list.
add_filter(
	'aql_query_vars',
	function ( $query_args ) {
		if ( empty( $query_args['meta_query'] ) ) {
			return $query_args;
		}
		foreach ( $query_args['meta_query'] as $index => $clause ) {
			if ( is_array( $clause ) && '{aql:my_favorites}' === ( $clause['value'] ?? '' ) ) {
				unset( $query_args['meta_query'][ $index ] );
				$favorites = get_user_meta( get_current_user_id(), 'favorite_posts', true );
				// array( 0 ) matches nothing when the user has no favorites.
				$query_args['post__in'] = $favorites ? array_map( 'absint', (array) $favorites ) : array( 0 );
			}
		}
		return $query_args;
	}
);
```

In the editor, add a meta query clause with any meta key, then pick My
Favorites as its value. Keep in mind:

- Your callback has to replace the token. Until it does, the clause compares
  against the literal `{aql:my_favorites}`, and a `NUMERIC` clause casts that
  to `0`.
- Removing a clause changes the meaning of an OR relation. The example suits
  AND relations, or a query with a single clause.
- In the editor preview, `get_current_user_id()` returns the user who is
  editing, not a site visitor.

##### Placeholder-aware custom controls

Custom SlotFill controls can reuse AQL's picker UI so their inputs accept
placeholders too:

```js
const { PlaceholderTextControl } = window.aql;

<PlaceholderTextControl
	label={ 'My Value' }
	value={ myValue }
	onChange={ ( next ) => setMyValue( next ) }
/>;
```

To build your own picker instead, use the `usePlaceholders` hook. It returns the
same list the menu shows, including anything added with `aql_placeholder_list`.
Each item has a `name`, `label`, and `description`. Store the token as
`{aql:name}`:

```js
const { usePlaceholders } = window.aql;
const { SelectControl } = window.wp.components;

const MyPlaceholderSelect = ( { value, onChange } ) => {
	const placeholders = usePlaceholders();

	return (
		<SelectControl
			label={ 'Dynamic value' }
			value={ value }
			options={ [
				{ label: 'None', value: '' },
				...placeholders.map( ( { name, label } ) => ( {
					label,
					value: `{aql:${ name }}`,
				} ) ),
			] }
			onChange={ onChange }
		/>
	);
};
```

Because resolution happens on the raw query attributes, any value your control
stores in the block's `query` attribute supports placeholders automatically.

##### A note on caching

The **Enable caching** option keys its transients on the resolved query vars, so
user-dependent placeholders like `{aql:user_id}` produce separate (correct) cache
entries per user, and `{aql:current_date}` re-resolves within the one-hour cache
lifetime at most one day behind.

Avoid **Enable caching** with `{aql:current_datetime}`, `{aql:current_time}`, or
`{aql:current_timestamp}`. Their values change every second, so the cache is almost
never reused and page loads keep storing new transients. Use a token that changes
less often, such as `{aql:current_date}` or `{aql:current_hour}`, or leave caching off.

### Tutorial

Using the example code above, you can make a custom extension plugin for AQL that will filter the displayed posts by author.

#### Step 1

Start by using the `@wordpress/create-block` package to scaffold all of the files we need. We will be removing all of the block-related ones but this tool can quickly get us set up and ready to go.

Run the following in the command line tool of your choice inside the wp-content folder of a local WordPress installation.

```bash
npx @wordpress/create-block custom-aql-extension

```

#### Step 2

Once the scaffold has been completed, delete all of the files in `custom-aql-extension/src` — we don't need them.

#### Step 3

Create a new file called `webpack.config.js` in the root of the directory with the following contents:

```js
// Import the original config from the @wordpress/scripts package.
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// Add a new entry point by extending the webpack config.
module.exports = {
	...defaultConfig,
	entry: {
		'aql-extension': './src/index.js',
	},
};
```

#### Step 4

Create an `index.js` file inside of the `./src` directory with the following contents:

```js
const { AQLControls, AQLControlsInheritedQuery } = window.aql;
import { registerPlugin } from '@wordpress/plugins';
import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const LoggedInUserControl = ( { attributes, setAttributes, context } ) => {
	const { query: { authorContent = false } = {} } = attributes;
	const { currentPostId, currentPostType } = context;
	return (
		<>
			<ToggleControl
				label={ __( 'Show content for logged in user only' ) }
				checked={ authorContent === true }
				onChange={ () => {
					setAttributes( {
						query: {
							...attributes.query,
							authorContent: ! authorContent,
						},
					} );
				} }
			/>
		</>
	);
};

registerPlugin( 'aql-extension', {
	render: () => {
		return (
			<>
				<AQLControls>
					{ ( props ) => <LoggedInUserControl { ...props } /> }
				</AQLControls>
				<AQLControlsInheritedQuery>
					{ ( props ) => <LoggedInUserControl { ...props } /> }
				</AQLControlsInheritedQuery>
			</>
		);
	},
} );
```

#### Step 5

Next open the scaffolded `index.php` file in the root directory and remove the existing code ( be sure to leave the header comments) and add the following to enqueue the JavaScript file.

```php
\add_action(
	'enqueue_block_editor_assets',
	function () {
		$extension_assets_file = plugin_dir_path( __FILE__ ) . 'build/aql-extension.asset.php';

		if ( file_exists( $extension_assets_file ) ) {
			$assets = include $extension_assets_file;
			\wp_enqueue_script(
				'aql-extension',
				plugin_dir_url( __FILE__ ). 'build/aql-extension.js',
				$assets['dependencies'],
				$assets['version'],
				true
			);
		}
	}
);
```

Next, add the following hooks to filter AQL

```php
/**
 * Add a filter to only show logged-in user content.
 *
 * @param array   $query_args  Arguments to be passed to WP_Query.
 * @param array   $block_query The query attribute retrieved from the block.
 * @param boolean $inherited   Whether the query is being inherited.
 */
function aql_extension_show_current_author_only( $query_args, $block_query, $inherited ) {
	if (
		isset( $block_query['authorContent'] ) &&
		true === filter_var( $block_query['authorContent'], FILTER_VALIDATE_BOOLEAN )
	) {
		$query_args['author'] = get_current_user_id();
	}
	return $query_args;
}

\add_filter( 'aql_query_vars', 'aql_extension_show_current_author_only', 10, 3 );
```

#### Step 6

Now that all the code is in place, back in your terminal run one of the following commands:

-   `npm run start` - starts development mode for the plugin that will rebuild when things change
-   `npm run build` - creates a production build of the plugin

Before you can use the plugin you need to run one of the two.

#### Step 7

Enable the plugin in your local WordPress environment
