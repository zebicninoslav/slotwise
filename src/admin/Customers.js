import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useResource } from '../shared/hooks';
import { formatDate } from '../shared/format';
import { Spinner, ErrorBox } from '../shared/ui';
import { PageHead } from './common';

export default function Customers() {
	const [ search, setSearch ] = useState( '' );
	const [ q, setQ ] = useState( '' );
	const { data, error, loading } = useResource( '/admin/customers', { search: q, limit: 200 } );
	return (
		<div className="sw-stack">
			<PageHead title={ __( 'Customers', 'slotwise' ) } subtitle={ __( 'Everyone who has booked, found by email.', 'slotwise' ) } />
			<form
				className="sw-search sw-search--wide"
				role="search"
				onSubmit={ ( e ) => {
					e.preventDefault();
					setQ( search );
				} }
			>
				<input className="sw-input" type="search" placeholder={ __( 'Search name, email or phone', 'slotwise' ) } aria-label={ __( 'Search customers', 'slotwise' ) } value={ search } onChange={ ( e ) => setSearch( e.target.value ) } />
			</form>
			{ error && <ErrorBox message={ error } /> }
			{ ! data && ! error && <Spinner /> }
			{ data && (
				<div className={ `sw-card sw-card--table ${ loading ? 'is-loading' : '' }` }>
					{ data.length ? (
						<table className="sw-table">
							<thead>
								<tr>
									<th>{ __( 'Name', 'slotwise' ) }</th>
									<th>{ __( 'Contact', 'slotwise' ) }</th>
									<th className="sw-num">{ __( 'Bookings', 'slotwise' ) }</th>
									<th>{ __( 'Last booking', 'slotwise' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ data.map( ( c ) => (
									<tr key={ c.id } className="sw-row" tabIndex="0" onClick={ () => ( window.location.hash = '#/bookings?when=all&customer=' + c.id ) } onKeyDown={ ( e ) => e.key === 'Enter' && ( window.location.hash = '#/bookings?when=all&customer=' + c.id ) }>
										<td>
											<strong>{ c.name }</strong>
										</td>
										<td>
											<span className="sw-block">{ c.email }</span>
											<span className="sw-muted">{ c.phone }</span>
										</td>
										<td className="sw-num">{ c.bookings }</td>
										<td>{ c.lastVisit ? formatDate( c.lastVisit ) : '—' }</td>
									</tr>
								) ) }
							</tbody>
						</table>
					) : (
						<p className="sw-empty">{ q ? __( 'Nobody matches.', 'slotwise' ) : __( 'No customers yet.', 'slotwise' ) }</p>
					) }
				</div>
			) }
		</div>
	);
}
