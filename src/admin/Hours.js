/**
 * Weekly hours editor and time-off list, used for the business and for staff.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post, del, errorMessage } from '../shared/api';
import { formatDate, time } from '../shared/format';
import { Button, Field } from '../shared/ui';
import { WEEKDAYS } from './common';

/**
 * @param {Object}   props
 * @param {Object}   props.week     { weekday: [ [ 'H:i', 'H:i' ], ... ] }
 * @param {Function} props.onChange New week.
 */
export function WeekEditor( { week, onChange } ) {
	const set = ( day, ranges ) => {
		const next = { ...week };
		if ( ranges.length ) {
			next[ day ] = ranges;
		} else {
			delete next[ day ];
		}
		onChange( next );
	};
	return (
		<div className="sw-week">
			{ WEEKDAYS().map( ( [ d, label ] ) => {
				const ranges = week[ d ] || [];
				const on = ranges.length > 0;
				return (
					<div key={ d } className={ `sw-week__day ${ on ? '' : 'is-off' }` }>
						<label className="sw-week__name">
							<input type="checkbox" checked={ on } onChange={ ( e ) => set( d, e.target.checked ? [ [ '09:00', '17:00' ] ] : [] ) } />
							<span>{ label }</span>
						</label>
						<div className="sw-week__ranges">
							{ ! on && <span className="sw-muted">{ __( 'Closed', 'slotwise' ) }</span> }
							{ ranges.map( ( r, i ) => (
								<span key={ i } className="sw-week__range">
									<input className="sw-input sw-input--time" type="time" value={ r[ 0 ] } aria-label={ sprintf( __( '%s start', 'slotwise' ), label ) } onChange={ ( e ) => set( d, ranges.map( ( x, j ) => ( j === i ? [ e.target.value, x[ 1 ] ] : x ) ) ) } />
									<span aria-hidden="true">–</span>
									<input className="sw-input sw-input--time" type="time" value={ r[ 1 ] === '24:00' ? '23:59' : r[ 1 ] } aria-label={ sprintf( __( '%s end', 'slotwise' ), label ) } onChange={ ( e ) => set( d, ranges.map( ( x, j ) => ( j === i ? [ x[ 0 ], e.target.value ] : x ) ) ) } />
									<button type="button" className="sw-icon-button sw-icon-button--quiet" aria-label={ __( 'Remove period', 'slotwise' ) } onClick={ () => set( d, ranges.filter( ( x, j ) => j !== i ) ) }>
										×
									</button>
								</span>
							) ) }
							{ on && (
								<button
									type="button"
									className="sw-link"
									onClick={ () => {
										const last = ranges[ ranges.length - 1 ];
										const start = last ? last[ 1 ] : '09:00';
										const h = Math.min( 23, Number( start.slice( 0, 2 ) ) + 1 );
										set( d, [ ...ranges, [ start, String( h ).padStart( 2, '0' ) + start.slice( 2 ) ] ] );
									} }
								>
									+ { __( 'Add period', 'slotwise' ) }
								</button>
							) }
						</div>
						{ on && d === 1 && (
							<button type="button" className="sw-link sw-week__copy" onClick={ () => onChange( Object.fromEntries( WEEKDAYS().map( ( [ x ] ) => [ x, x <= 5 ? ranges : week[ x ] ] ).filter( ( [ , v ] ) => v && v.length ) ) ) }>
								{ __( 'Copy to weekdays', 'slotwise' ) }
							</button>
						) }
					</div>
				);
			} ) }
		</div>
	);
}

/**
 * Time off list with an add form.
 *
 * @param {Object}   props
 * @param {Array}    props.list      Entries.
 * @param {Object}   props.owner     { staffId, serviceId }.
 * @param {Function} props.onChange  Reload.
 * @param {Function} props.toast     Toast.
 * @param {string}   props.today     Y-m-d.
 */
export function TimeOff( { list, owner, onChange, toast, today, labels = {} } ) {
	const [ form, setForm ] = useState( { from: today, to: today, start: '', end: '', note: '' } );
	const [ partial, setPartial ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const add = ( e ) => {
		e.preventDefault();
		setBusy( true );
		post( '/admin/time-off', { ...owner, ...form, start: partial ? form.start : '', end: partial ? form.end : '' } )
			.then( () => {
				toast( __( 'Saved.', 'slotwise' ) );
				setForm( { ...form, note: '' } );
				onChange();
			} )
			.catch( ( err ) => toast( errorMessage( err ), true ) )
			.finally( () => setBusy( false ) );
	};
	const remove = ( id ) =>
		del( '/admin/time-off/' + id )
			.then( onChange )
			.catch( ( err ) => toast( errorMessage( err ), true ) );
	return (
		<div className="sw-timeoff">
			{ list.length ? (
				<ul className="sw-timeoff__list">
					{ list.map( ( o ) => (
						<li key={ o.id }>
							<span>
								<strong>{ o.from === o.to ? formatDate( o.from ) : `${ formatDate( o.from ) } – ${ formatDate( o.to ) }` }</strong>
								{ o.start ? ` · ${ time( o.start ) }–${ time( o.end ) }` : ` · ${ __( 'all day', 'slotwise' ) }` }
								{ o.note && <span className="sw-muted"> · { o.note }</span> }
							</span>
							<button type="button" className="sw-icon-button sw-icon-button--quiet" aria-label={ __( 'Remove', 'slotwise' ) } onClick={ () => remove( o.id ) }>
								×
							</button>
						</li>
					) ) }
				</ul>
			) : (
				<p className="sw-muted">{ labels.empty || __( 'No time off planned.', 'slotwise' ) }</p>
			) }
			<form className="sw-timeoff__form" onSubmit={ add }>
				<Field label={ __( 'From', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="date" required value={ form.from } onChange={ ( e ) => setForm( { ...form, from: e.target.value, to: e.target.value > form.to ? e.target.value : form.to } ) } /> }</Field>
				<Field label={ __( 'To', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="date" required min={ form.from } value={ form.to } onChange={ ( e ) => setForm( { ...form, to: e.target.value } ) } /> }</Field>
				<label className="sw-check sw-timeoff__partial">
					<input type="checkbox" checked={ partial } onChange={ ( e ) => setPartial( e.target.checked ) } /> { __( 'Only some hours', 'slotwise' ) }
				</label>
				{ partial && (
					<>
						<Field label={ __( 'Start', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="time" required value={ form.start } onChange={ ( e ) => setForm( { ...form, start: e.target.value } ) } /> }</Field>
						<Field label={ __( 'End', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="time" required value={ form.end } onChange={ ( e ) => setForm( { ...form, end: e.target.value } ) } /> }</Field>
					</>
				) }
				<Field label={ __( 'Reason', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" value={ form.note } placeholder={ labels.placeholder || __( 'Holiday, training…', 'slotwise' ) } onChange={ ( e ) => setForm( { ...form, note: e.target.value } ) } /> }</Field>
				<Button type="submit" variant="secondary" busy={ busy }>
					{ labels.add || __( 'Add time off', 'slotwise' ) }
				</Button>
			</form>
		</div>
	);
}
