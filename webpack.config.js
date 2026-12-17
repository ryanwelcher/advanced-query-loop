// Import the original config from the @wordpress/scripts package.
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// Add any a new entry point by extending the webpack config.
module.exports = {
	...defaultConfig,
	entry: {
		...defaultConfig.entry(),
		variations: './src/variations/index.js',
		// Separate entry: only enqueued on sites with the WP 7.0 AI platform.
		'ai-query-generator': './src/plugins/ai-query-generator.js',
	},
	output: {
		...defaultConfig.output,
		library: [ 'aql' ],
	},
	devServer: {
		...defaultConfig.devServer,
		allowedHosts: 'all', // Allow Fast Refresh access from any host. This is useful for testing in different environments.
	},
};
