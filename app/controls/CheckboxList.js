import { ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { useContext } from '@wordpress/element';
import { getProperty } from 'dot-prop';
import { SettingsContext } from '../SettingsContext';

const CheckboxList = ( { name, options, description } ) => {
	const { settings, updateSettings } = useContext( SettingsContext );
	const saved = getProperty( settings, name, [] );

	// Show saved values that have no option (e.g. a taxonomy from an imported post type) so users can turn them off.
	const allOptions = { ...options };
	saved.filter( value => ! ( value in options ) ).forEach( value => {
		allOptions[ value ] = sprintf( __( '%s (not registered)', 'mb-custom-post-type' ), value );
	} );

	const update = ( value, checked ) => {
		let newSaved = [ ...saved ];
		if ( checked ) {
			newSaved.push( value );
		} else {
			newSaved = newSaved.filter( option => option !== value );
		}
		updateSettings( { [ name ]: newSaved } );
	};

	return (
		<div className="mb-cpt-field">
			<div className="mb-cpt-input">
				{ description && <p className="mb-cpt-description">{ description }</p> }
				{
					Object.entries( allOptions ).map( ( [ value, label ] ) => (
						<ToggleControl key={ value } checked={ saved.includes( value ) } label={ label } onChange={ checked => update( value, checked ) } className="mb-cpt-toggle" />
					) )
				}
			</div>
		</div>
	);
};

export default CheckboxList;