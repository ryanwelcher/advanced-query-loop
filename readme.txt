=== Advanced Query Loop ===
Contributors: welcher
Tags: Query Loop, Custom Queries, Advanced Queries, Post Meta, Taxonomy
Requires at least: 6.7
Tested up to: 7.2
Stable tag: 6.0.0
Requires PHP: 7.4
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Transform your Query Loop blocks into powerful, flexible content engines! 🚀

== Description ==

**Supercharge your queries without any code**

Tired of the limitations of standard Query Loop blocks? Advanced Query Loop gives you the superpowers you need to create sophisticated, dynamic content queries that go far beyond the basics. Whether you're building a portfolio, news site, or complex content hub, this plugin puts you in complete control of your content display.

**What makes Advanced Query Loop special?**

* **No coding required** - Everything works through an intuitive visual interface
* **Powerful query building** - Create complex queries that would normally require custom code
* **Flexible and extensible** - Built with developers in mind, but accessible to everyone
* **Performance optimized** - Smart caching and efficient queries keep your site fast

=== Support & Community ===

Need help? We've got you covered!

* **WordPress.org Support Forum**: [Get help here](https://wordpress.org/support/plugin/advanced-query-loop/)
* **GitHub Repository**: [Report issues & contribute](https://github.com/ryanwelcher/advanced-query-loop)
* **Interactive Demo**: [Try Advanced Query Loop in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/ryanwelcher/advanced-query-loop/trunk/_blueprints/blueprint.json) - a self-contained demo site with seeded content and a step-by-step guide for every feature panel

=== Powerful Features at Your Fingertips ===

Controls are organized into grouped panels in the block inspector: AQL: Post, AQL: Taxonomy, AQL: Meta, AQL: Date, AQL: Order by, AQL: Performance, and AQL: Advanced. A trailing AQL: Extensions panel appears only when a third-party extension has registered controls via the AQL SlotFills.

==== 🏷️ Advanced Taxonomy Queries ====

Build sophisticated taxonomy queries that let you filter content by multiple categories, tags, or custom taxonomies. Create complex relationships between different taxonomy terms to display exactly the content you want.

==== 📝 Multiple Post Types ====

Don't limit yourself to just posts! Query across multiple post types simultaneously. Perfect for portfolios, news sites, or any site that needs to display different types of content together.

==== 🎯 Smart Post Inclusion ====

Take full control over which posts appear in your query:
* **Manual selection**: Choose specific posts by title or ID
* **Child items only**: Show only child posts of the current content
* **Dynamic filtering**: Combine multiple inclusion rules

==== 🚫 Intelligent Post Exclusion ====

Keep your queries clean and relevant:
* **Exclude current post**: Automatically hide the post being viewed (uses core's toggle on WordPress 7.1+)
* **Exclude a list of posts**: Curate a list of posts to exclude from the query

==== 🔍 Advanced Post Meta Queries ====

Create powerful meta queries without touching code:
* **Multiple conditions**: Combine different meta fields and values
* **Flexible comparisons**: Use equals, not equals, greater than, less than, and more
* **Logical operators**: Combine queries with AND/OR logic
* **ACF integration**: Works seamlessly with Advanced Custom Fields

==== 📅 Dynamic Date Queries ====

Time-based content has never been easier:
* **Relative dates**: Show content from last 1, 3, 6, or 12 months
* **Before/after current**: Display content relative to the current date
* **Custom date ranges**: Set specific start and end dates
* **Multiple date conditions**: Combine different date rules

==== 📊 Flexible Sorting Options ====

Sort your content exactly how you want:
* **Author**: Sort by post author
* **Date**: Sort by publication date
* **Last Modified**: Sort by last update
* **Title**: Alphabetical sorting
* **Meta Values**: Sort by custom field values
* **Random**: Shuffle your content
* **Menu Order**: Use custom ordering
* **Name**: Sort by post slug
* **Post ID**: Sort by post ID
* **Comment Count**: Sort by engagement
* **Included Posts**: Sort by post inclusion order
* **Multi-property ordering**: Order by multiple properties (primary + secondary sort), including meta values; posts without the meta key sort last in descending order. Applies to non-inherited queries only

==== ⚡ Performance Optimization ====

* **Disable pagination**: Reduce query overhead by turning off pagination when it is not needed
* **Enable caching**: Store query results in a transient for one hour to reduce database load on subsequent page loads. The caching toggle is unavailable when the order is set to Random, and switching to Random order will clear any existing caching setting
* **Efficient queries**: Optimized database queries for better performance

==== 🎭 Dynamic Placeholders ====

Use values like Current Post ID, Author ID, Logged-in User ID, Current Term ID, or Current Date in meta queries: pick one from the Meta Value field's Insert dynamic value menu, or type values as usual.
* **Built-in placeholders**: Current post, parent, author, user, and archive term IDs; the current date (YYYY-MM-DD or YYYYMMDD), date and time, time, and timestamp; current year, month, day, hour, and week; and dates 1, 3, 6, or 12 months in the past or future, all in the site timezone
* **Editor preview**: See resolved values in the block editor before publishing
* **Extensible**: Register custom placeholders with simple PHP filters. [See the documentation and examples](https://github.com/ryanwelcher/advanced-query-loop/blob/trunk/extending-aql.md#dynamic-placeholders)

==== 🆔 Query Identifier ====

Give any AQL block a unique Query ID from the AQL: Advanced panel. Developers can then target that specific block with the `aql_query_vars` filter to modify its query arguments in code without affecting other Query Loop blocks on the page.

=== Customization & Extensibility ===

==== Filter Available Controls ====

Don't need all the features? No problem! You can easily hide specific controls using the `aql_allowed_controls` filter:

`
add_filter(
	'aql_allowed_controls',
	function( $controls ) {
		// Remove specific controls you don't need
		$to_exclude = array( 'additional_post_types', 'taxonomy_query_builder' );
		return array_filter( $controls, function( $control ) use ( $to_exclude ) {
			return ! in_array( $control, $to_exclude, true );
		} );
	}
);
`

==== Available Control Identifiers ====

* `'additional_post_types'` - Multiple post type selection
* `'taxonomy_query_builder'` - Advanced taxonomy queries
* `'post_meta_query'` - Meta field queries
* `'post_order'` - Sorting options
* `'exclude_current_post'` - Current post exclusion (deprecated: only affects the legacy toggle, not core's toggle on WordPress 7.1+)
* `'exclude_posts'` - Exclude a curated list of posts
* `'include_posts'` - Manual post inclusion
* `'child_items_only'` - Child post filtering
* `'date_query_dynamic_range'` - Date range queries
* `'date_query_relationship'` - Date query logic
* `'pagination'` - Pagination controls
* `'enable_caching'` - Query result caching
* `'query_id'` - Query identifier for targeting a specific block in the `aql_query_vars` filter
* `'hide_empty'` - Hide the entire block when the query has no results

==== Developer-Friendly ====

Advanced Query Loop is built with developers in mind:
* **Extensible architecture**: Add your own custom controls
* **Well-documented hooks**: Easy integration with your themes and plugins
* **Clean code**: Follows WordPress coding standards
* **Comprehensive testing**: Thoroughly tested for reliability

=== Getting Started ===

1. **Install and activate** the plugin
2. **Add a Query Loop block** to your page or post
3. **Look for the "Advanced Query Loop" variation** in the block inserter
4. **Configure your query** using the intuitive controls
5. **Preview and publish** your dynamic content!

=== Perfect For ===

* **Portfolio websites** - Showcase work with sophisticated filtering
* **News and magazine sites** - Display content by category, date, and more
* **E-commerce sites** - Filter products by custom fields and taxonomies
* **Educational platforms** - Organize content by course, level, or topic
* **Real estate sites** - Filter properties by location, price, and features
* **Any site needing advanced content queries** - The possibilities are endless!

== Screenshots ==

1. Combine post types into a single query.
2. Build complicated meta queries using the Meta query builder.
3. Build advanced taxonomy queries using the Taxonomy query builder.
4. Streamline the performance for each query.

== Changelog ==
= 6.0.0 =
* Hand the Exclude current post control over to core's Query Loop toggle (`excludeCurrent`) on WordPress 7.1+, migrating the legacy `exclude_current` setting automatically when a block is edited. The AQL toggle remains for older sites and for existing blocks that can't be migrated, such as those in synced patterns.
* Keep exclusions core has already applied (its Exclude current toggle and exclude list) when AQL's Exclude posts or legacy Exclude current post controls are also set, instead of overwriting them.
* Fix the legacy Exclude current post setting hiding an unrelated post on archive, search and latest posts templates.
* New: Dynamic placeholders for query values ({aql:current_post_id}, {aql:current_post_parent_id}, {aql:author_id}, {aql:user_id}, {aql:current_term_id}, {aql:current_date}, {aql:current_date_compact}, {aql:current_datetime}, {aql:current_time}, {aql:current_timestamp}, current year/month/day/hour/week, and dates 1 to 12 months in the past or future) with an editor picker, plus aql_resolve_placeholder / aql_placeholder_list filters for extenders. Props @roborourke for the date function idea in #158.

= 5.0.0 =
* Bump Tested up to for WordPress 7.1.
* Raise the minimum supported WordPress version to 6.7.
* Remove the pre-Gutenberg-19 legacy per page/offset/max count controls (core's Query block has provided them since WordPress 6.7).
* Order by multiple properties (primary + secondary sort), including meta values, for non-inherited queries.
* Reorganize inspector controls into grouped panels (AQL: Post, Taxonomy, Meta, Date, Order by, Performance, Advanced).
* Add an "AQL: Extensions" panel for third-party controls (formerly inside "Advanced Query Settings"), shown only when extensions are registered.
* Inherited queries use the same trailing "AQL: Extensions" panel (replacing the always-visible "Advanced Query Settings" panel), shown only when extensions are registered.
* Split date filters into separate Dynamic range and Date relationship options.

= 4.4.1 =
* Add optional chaining to fix crash on templates
* Fix ExcludePostsControl fetching all posts (props @PatelUtkars)

= 4.4.0 =
* Add transient caching for query results and related UI control.
* Add current post ID and post type to context for SlotFill extensions.
* Add E2E tests using Playground and expand unit test coverage.
* Add static linting for PHP and JavaScript.
* Fix and improve caching controls.
* Fix TypeError crash when window.aql.allowedControls is undefined.
* Fix Exclude Current Post for synced patterns and templates.
* Fix Post ID ordering not working on the frontend.
* Fix post meta fetching to include all selected post types.
* Small fixes to pass Plugin Check plugin tests.

= 4.3.0 =
* Exclude posts (props @darylldoyle, @Pulsar-X).
* Updated Post Meta Query UI
* Fixed showing child pages only.

= 4.2.0 =
* Fix taxonomy pagination limit (props @NickOrtiz).
* Allow controls to be filtered at the code level.

= 4.1.2 =
* Harden up the code to remove a warning.
* Resurrect the disable pagination toggl

= 4.1.1 =
* Allow extended orderby values for all publicly queryable post types (props @ocean90)
* Decode entities in the FormTokenField for post inclusion.
* Fix post type merge issue to retain default post type on frontend (props @mehidi258)

= 4.1.0 =
* The control for Pagination controls has been removed and now is automatically enabled/disabled based whether the Pagination block is in the template.
* Bug fixes.

= 4.0.2 =
* Bug fixes

= 4.0.1 =
* A few small bug fixes courtesy of @gvgvgvijayan

= 4.0.0 =
* Introducing the new Taxonomy Builder!
* Show children of current item only.
* Adds before and after current date controls
* Clean up the UI.

= 3.2.0 =
* Adds the ability to exclude posts by category (props @ghost-ng)
* Adds the ability to disable pagination.
* Deprecate controls that were moved into the Query Loop block in Gutenberg 19.
* Fix fatal error when post include array was empty.

= 3.1.1 =
* Add better SVG that works in all usages
* Change ranges to allow to not include the current date
* Trim whitespace from title.rendered

= 3.1.0 =
* Add dynamic date ranges to see posts from the last 1, 3, 6 and 12 months.
* Insert a new instance by typing "AQL" or "aql" and pressing enter.
* Adds sorting by Name (props @philbee).
* Bug fixes.

= 3.0.1 =
* Addresses some PHP fatal errors caused by type hinting.

= 3.0.0 =
* Add Sorting by Included Posts IDs.
* Add sorting by Comment Count.
* Major restructure for processing the query params.
* Add release-drafter workflow.

= 2.2.5 =
* Fixes issue with Exclude Current Post not being correctly set on templates.

= 2.2.4 =
* Fixes an issue with the Exclude Current Post toggle causing the block to crash in some circumstances

= 2.2.3 =
* Adds a Include Posts tool to allow manual curation of content to display (@props jenniferfarhat)

= 2.1.3 =
* Fixes issues in PHP 8 and the date query. (props @krokodok)

= 2.1.2 =
* Fixes issue with empty search parameter causing incorrect template to load (props @StreetDog71)
* Fixes issue with all post type not being loaded ( props @aaronware)

= 2.1.1 =
* Fixes issue with multiple AQL instances having settings leaked to each other.

= 2.1.0 =
* ACF custom fields now show in the auto-complete dropdown list for Post Meta Queries ( props to @jvanja  )
* Adds sort by Post ID ( props to @markhowellsmead )
* Fixes a typo in the Order By label.
* Fixes a bug where a second AQL instances was getting post meta query values from the first.

= 2.0.0 =
* Due to a change in core, Post Count can no longer be overridden when the block is set to inherit the query.
* Adds Exclude current post option. Props to @Pulsar-X
* Bump Tested Up To for 6.4
* Adds better instructions for creating extension plugins.

= 1.5.1 =
* Adds EXISTS as a compare option for Post Meta Queries.

= 1.5 =
* Moves all controls into a single panel titled "Advanced Query Settings".
* Exposes SlotFills and filters to allow extension of plugin to add any featured you want.
* Minor PHP warning fixes.

= 1.4.3 =
* Addresses translations from https://translate.wordpress.org/ not loading. HUGE thank you to @himaartwp for opening the issue and to everyone that helped with the Japanese translation!
* Fixes minor php warnings in the editor

= 1.4.2 =
* Addresses an issue where `noindex` was being added incorrectly due to an empty parameter. Props to @pedjas for reporting.
* Small fixes to address some PHP warnings.

= 1.4.1 =
* Small fixes to address some PHP warnings.

= 1.4.0 =
* Adds Menu Order to the sort by options. Props to @jvanja for the Pull Request *

= 1.3.0 =
* Adds support for sorting by Meta Value, Meta Value Num, and Random.
* Adds transform to convert existing Query Loop instances into Advanced Query Loop blocks.
* Adds a release command.
* Adds support for querying multiple post types.

= 1.2.1 =
* Fixes missing controls when not inheriting the query. Props to @cvladan for opening the support thread.

= 1.2.0 =
* Introduce Post Order controls to sort by Author, Date, Last Modified Date, or Title in ascending or descending order. Props to @asterix for the suggestion of adding Last Modified Date.
* Enable Post Count and Post Order controls even when inheriting the query.

= 1.1.0 =
* Allow manual input of post meta. Props to @svenl77 for opening the support thread.

= 1.0.5 =
* PRO TIP: Include the PHP files when you release the plugin :/

= 1.0.4 =
* Adds custom icon.
* Under the hood restructuring of code.

= 1.0.3 =
* Small fix for PHP 8. Props to @markus9312 for opening the support thread.

= 1.0.2 =
* Fix various PHP notices. Props to @wildworks for opening the support thread.
* Add some information to the readmes.

= 1.0.1 =
* Small fix to no longer show an empty pattern after inserting the block.

= 1.0.0 =
* Initial release with support for post count, offset, post meta, and date queries.
