/**
 * Builds the booking and admin apps with esbuild.
 *
 * - JSX compiles to wp.element (WordPress' React).
 * - @wordpress/* imports map to the wp.* globals WordPress already loads.
 * - Writes build/index.asset.php with the script dependencies and a content hash,
 *   the same contract as @wordpress/scripts.
 *
 * npm run build   |   npm run start (watch)
 */
import * as esbuild from 'esbuild';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const watch = process.argv.includes( '--watch' );
const toCamel = ( s ) => s.replace( /-([a-z])/g, ( _, c ) => c.toUpperCase() );
const deps = { booking: new Set( [ 'wp-element' ] ), admin: new Set( [ 'wp-element' ] ) };
const entryOf = ( importer ) => ( importer.includes( '/src/admin/' ) ? [ 'admin' ] : importer.includes( '/src/booking/' ) ? [ 'booking' ] : [ 'booking', 'admin' ] );

const wpGlobals = {
	name: 'wp-globals',
	setup( build ) {
		build.onResolve( { filter: /^@wordpress\// }, ( args ) => {
			entryOf( args.importer ).forEach( ( e ) => deps[ e ].add( 'wp-' + args.path.replace( '@wordpress/', '' ) ) );
			return { path: args.path, namespace: 'wp-global' };
		} );
		build.onLoad( { filter: /.*/, namespace: 'wp-global' }, ( args ) => {
			const pkg = args.path.replace( '@wordpress/', '' );
			return { contents: `module.exports = window.wp.${ toCamel( pkg ) };`, loader: 'js' };
		} );
	},
};

const writeAsset = () => {
	for ( const entry of [ 'booking', 'admin' ] ) {
		const hash = createHash( 'sha256' )
			.update( readFileSync( join( root, `build/${ entry }.js` ) ) )
			.update( readFileSync( join( root, `build/${ entry }.css` ) ) )
			.digest( 'hex' )
			.slice( 0, 20 );
		const list = [ ...deps[ entry ] ].sort().map( ( d ) => `'${ d }'` ).join( ', ' );
		writeFileSync(
			join( root, `build/${ entry }.asset.php` ),
			`<?php defined( 'ABSPATH' ) || exit; return array( 'dependencies' => array( ${ list } ), 'version' => '${ hash }' );\n`
		);
	}
};

mkdirSync( join( root, 'build' ), { recursive: true } );

const options = {
	entryPoints: { booking: join( root, 'src/booking/index.js' ), admin: join( root, 'src/admin/index.js' ) },
	outdir: join( root, 'build' ),
	bundle: true,
	format: 'iife',
	target: [ 'es2020', 'chrome100', 'firefox100', 'safari15' ],
	minify: ! watch,
	legalComments: 'none',
	jsx: 'transform',
	jsxFactory: 'window.wp.element.createElement',
	jsxFragment: 'window.wp.element.Fragment',
	loader: { '.js': 'jsx' },
	plugins: [ wpGlobals ],
	logLevel: 'info',
};

if ( watch ) {
	const ctx = await esbuild.context( {
		...options,
		plugins: [ wpGlobals, { name: 'asset', setup: ( b ) => b.onEnd( writeAsset ) } ],
	} );
	await ctx.watch();
} else {
	await esbuild.build( options );
	writeAsset();
}
