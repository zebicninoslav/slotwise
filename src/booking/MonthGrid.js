import { __ } from '@wordpress/i18n';
import { monthLabel, addMonths, weekdays, leadingBlanks } from '../shared/format';
import { Spinner, ErrorBox } from '../shared/ui';

/**
 * Month calendar used by all three booking types.
 *
 * @param {Object}   props
 * @param {string}   props.month     Y-m shown.
 * @param {Function} props.setMonth  Change month.
 * @param {string}   props.first     First month allowed (Y-m).
 * @param {Array}    props.days      Days from /availability, or null while loading.
 * @param {string}   props.error     Load error.
 * @param {Function} props.onRetry   Retry loading.
 * @param {Function} props.cell      ( day ) => { disabled, selected, className, label, extra }.
 * @param {Function} props.onPick    ( day ) => void.
 * @param {string}   props.today     Y-m-d.
 */
export default function MonthGrid( { month, setMonth, first, days, error, onRetry, cell, onPick, today, legend } ) {
	return (
		<div className="sw-cal">
			<div className="sw-cal__head">
				<button type="button" className="sw-icon-button" onClick={ () => setMonth( addMonths( month, -1 ) ) } disabled={ month <= first } aria-label={ __( 'Previous month', 'slotwise' ) }>
					‹
				</button>
				<h3 className="sw-cal__title" aria-live="polite">
					{ monthLabel( month ) }
				</h3>
				<button type="button" className="sw-icon-button" onClick={ () => setMonth( addMonths( month, 1 ) ) } disabled={ month >= addMonths( first, 24 ) } aria-label={ __( 'Next month', 'slotwise' ) }>
					›
				</button>
			</div>
			{ error && <ErrorBox message={ error } onRetry={ onRetry } /> }
			{ ! days && ! error && <Spinner /> }
			{ days && (
				<div className="sw-cal__grid" role="grid" aria-label={ monthLabel( month ) }>
					{ weekdays().map( ( w ) => (
						<span key={ w } className="sw-cal__weekday" role="columnheader">
							{ w }
						</span>
					) ) }
					{ Array.from( { length: leadingBlanks( month ) } ).map( ( _, i ) => (
						<span key={ 'b' + i } />
					) ) }
					{ days.map( ( d ) => {
						const c = cell( d );
						return (
							<button
								key={ d.date }
								type="button"
								role="gridcell"
								className={ `sw-day sw-day--${ d.status } ${ c.className || '' } ${ d.date === today ? 'is-today' : '' }` }
								aria-selected={ !! c.selected }
								aria-label={ c.label }
								title={ c.title }
								disabled={ c.disabled }
								onClick={ () => onPick( d ) }
							>
								<span className="sw-day__n">{ Number( d.date.slice( 8 ) ) }</span>
								{ c.extra && <span className="sw-day__extra">{ c.extra }</span> }
							</button>
						);
					} ) }
				</div>
			) }
			{ days && legend }
		</div>
	);
}
