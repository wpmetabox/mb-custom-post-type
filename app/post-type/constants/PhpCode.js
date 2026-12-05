import { checkboxList, general, labels, spaces, text, translatableText } from '../../code';

const advanced = settings => {
	const ignore = [ 'slug', 'function_name', 'text_domain', 'label', 'labels', 'description', 'rest_base', 'show_in_menu', 'menu_icon', 'menu_position', 'parent', 'capability_type', 'has_archive', 'archive_slug', 'rewrite', 'supports', 'taxonomies', 'icon_type', 'icon', 'icon_svg', 'icon_custom', 'font_awesome', 'remove_base' ];

	let keys = Object.keys( settings ).filter( key => !ignore.includes( key ) );
	return keys.map( key => general( settings, key ) ).join( ",\n\t\t" );
};

const showInMenu = settings => {
	let value = settings.show_in_menu === 'custom' ? settings.parent : settings.show_in_menu;
	if ( value === 'true' ) {
		value = true;
	} else if ( value === 'false' ) {
		value = false;
	}
	value = [ true, false ].includes( value ) ? value : `'${ value }'`;
	let code = `'show_in_menu'${ spaces( settings, 'show_in_menu' ) } => ${ value },`;
	if ( value === true ) {
		code += `\n\t\t${ general( settings, 'menu_position' ) },`;
	}
	return code;
};

const menu_icon = settings => {
	let value_type = settings.icon_type ? `'${ settings.icon_type }'` : settings.icon_type;
	let value = settings.icon ? `'${ settings.icon }'` : settings.icon;

	if ( value_type == `'dashicons'` ) {
		value = settings.icon ? `'${ settings.icon }'` : settings.icon;
	} else if ( value_type == `'svg'` ) {
		value = settings.icon_svg ? `'${ settings.icon_svg }'` : settings.icon_svg;
	} else if ( value_type == `'custom'` ) {
		value = settings.icon_custom ? `'${ settings.icon_custom }'` : settings.icon_custom;
	} else if ( value_type == `'font_awesome'` ) {
		value = settings.font_awesome ? `'${ settings.font_awesome }'` : settings.font_awesome;
	}

	return `'menu_icon'${ spaces( settings, 'menu_icon' ) } => ${ value }`;

};

// Same as sanitize_key( remove_accents( $name ) ) in PostTypeRegister::get_capability_name().
// shortcut: covers accents that NFD removes plus "đ", not every remove_accents() rule or legacy cap names; upgrade if users report it.
const capabilityName = name => ( name || '' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /đ/gi, 'd' ).toLowerCase().replace( /[^a-z0-9_-]/g, '' );

// Custom capability type is converted to [ singular, plural ] + map_meta_cap, see PostTypeRegister::parse_capabilities().
const capabilityType = settings => {
	if ( settings.capability_type !== 'custom' ) {
		return text( settings, 'capability_type' );
	}
	const singular = capabilityName( settings.labels?.singular_name );
	let plural = capabilityName( settings.labels?.name );
	if ( plural === singular ) {
		plural += 's';
	}
	return `'capability_type'${ spaces( settings, 'capability_type' ) } => ['${ singular }', '${ plural }'],
		'map_meta_cap'${ spaces( settings, 'map_meta_cap' ) } => true`;
};

const archive = settings => {
	let value = settings.archive_slug ? `'${ settings.archive_slug }'` : settings.has_archive;
	return `'has_archive'${ spaces( settings, 'has_archive' ) } => ${ value }`;
};

const rewrite = settings => {
	const value = [];
	if ( settings.rewrite.slug ) {
		value.push( text( settings.rewrite, 'slug' ) );
	}
	value.push( general( settings.rewrite, 'with_front' ) );
	const mask = settings.rewrite.ep_mask;
	if ( MBCPT.ep_mask_options.includes( mask ) || typeof mask === 'number' ) {
		value.push( general( settings.rewrite, 'ep_mask' ) );
	}

	return `'rewrite'${ spaces( settings, 'rewrite' ) } => [
			${ value.join( ",\n\t\t\t" ) },
		]`;
};

const PhpCode = settings => {
	return `<?php
add_action( 'init', '${ settings.function_name || DefaultSettings.function_name }' );
function ${ settings.function_name || DefaultSettings.function_name }() {
	$labels = [
		${ labels( settings ) },
	];
	$args = [
		${ translatableText( settings, 'label' ) },
		'labels'${ spaces( settings, 'labels' ) } => $labels,
		${ text( settings, 'description' ) },
		${ advanced( settings ) },
		${ archive( settings ) },
		${ text( settings, 'rest_base' ) },
		${ showInMenu( settings ) }
		${ menu_icon( settings ) },
		${ capabilityType( settings ) },
		${ checkboxList( settings, 'supports', false ) },
		${ checkboxList( settings, 'taxonomies', '[]' ) },
		${ rewrite( settings ) },
	];

	register_post_type( '${ settings.slug.replace( /\\/g, '\\\\' ).replace( /\'/g, '\\\'' ) }', $args );
}`;
};

export default PhpCode;
