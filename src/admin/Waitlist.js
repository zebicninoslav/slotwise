/**
 * Waiting list: who waits for which full date, who was told a place is free.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResource } from '../shared/hooks';
import { post, del, errorMessage } from '../shared/api';
import { Button, Spinner, ErrorBox } from '../shared/ui';
import { PageHead } from './common';
import { formatDate } from '../shared/format';

const W_STATUS = {
	waiting: () => __( 'Waiting', 'slotwise' ),
	notified: () => __( 'Told a place is free', 'slotwise' ),
	booked: () => __( 'Booked', 'slotwise' ),
	expired: () => __( 'Date passed', 'slotwise' ),
	removed: () => __( 'Removed', 'slotwise' ),
};

export default function Waitlist( { ctx } ) {
	const [ status, setStatus ] = useState( 'open' );
	const [ service, setService ] = useState( '' );
	const [ busy, setBusy ] = useState( 0 );
	const { data, error, loading, reload } = useResource( '/admin/waitlist', { status, service } );

	const act = ( id, p, msg ) => {
		setBusy( id );
		p.then( () => {
			ctx.toast( msg );
			reload( true );
		} )
			.catch( ( e ) => ctx.toast( errorMessage( e ), true ) )
			.finally( () => setBusy( 0 ) );
	};

	return (
		<div className="sw-stack">
			<PageHead title={ __( 'Waiting list', 'slotwise' ) } subtitle={ __( 'People waiting for a full date. When a place frees up, everyone waiting for it gets an email straight away.', 'slotwise' ) } />
			<div className="sw-filters">
				<div className="sw-segment" role="group" aria-label={ __( 'Show', 'slotwise' ) }>
					{ [
						[ 'open', __( 'Open', 'slotwise' ) ],
						[ 'booked', __( 'Booked', 'slotwise' ) ],
						[ 'all', __( 'All', 'slotwise' ) ],
					].map( ( [ k, l ] ) => (
						<button key={ k } type="button" aria-pressed={ status === k } onClick={ () => setStatus( k ) }>
							{ l }
						</button>
					) ) }
				</div>
				<select className="sw-input sw-input--auto" aria-label={ __( 'Service', 'slotwise' ) } value={ service } onChange={ ( e ) => setService( e.target.value ) }>
					<option value="">{ __( 'All services', 'slotwise' ) }</option>
					{ ctx.services.map( ( s ) => (
						<option key={ s.id } value={ s.id }>
							{ s.name }
						</option>
					) ) }
				</select>
			</div>
			{ error && <ErrorBox message={ error } onRetry={ () => reload() } /> }
			{ ! data && ! error && <Spinner /> }
			{ data && (
				<div className={ `sw-card sw-card--table ${ loading ? 'is-loading' : '' }` }>
					{ data.length ? (
						<table className="sw-table">
							<thead>
								<tr>
									<th>{ __( 'Waiting for', 'slotwise' ) }</th>
									<th>{ __( 'Customer', 'slotwise' ) }</th>
									<th>{ __( 'Status', 'slotwise' ) }</th>
									<th>
										<span className="sw-sr">{ __( 'Actions', 'slotwise' ) }</span>
									</th>
								</tr>
							</thead>
							<tbody>
								{ data.map( ( w ) => (
									<tr key={ w.id }>
										<td>
											<span className="sw-dot" style={ { background: w.service.color } } /> <strong>{ w.service.name }</strong>
											{ w.quantity > 1 && <span className="sw-muted"> × { w.quantity }</span> }
											<span className="sw-muted sw-sub">
												{ w.when }
												{ w.staff && ' · ' + w.staff.name }
											</span>
										</td>
										<td>
											<strong>{ w.customer ? w.customer.name : '—' }</strong>
											<span className="sw-muted sw-sub">
												{ w.customer && [ w.customer.email, w.customer.phone ].filter( Boolean ).join( ' · ' ) }
											</span>
										</td>
										<td>
											<span className={ `sw-wl-status sw-wl-status--${ w.status }` }>{ W_STATUS[ w.status ] ? W_STATUS[ w.status ]() : w.status }</span>
											<span className="sw-muted sw-sub sw-small">
												{ w.notifiedAt
													? sprintf( __( 'Emailed %s', 'slotwise' ), formatDate( w.notifiedAt.slice( 0, 10 ), { day: 'numeric', month: 'short' } ) + ' ' + w.notifiedAt.slice( 11, 16 ) )
													: sprintf( __( 'Joined %s', 'slotwise' ), formatDate( w.createdAt.slice( 0, 10 ), { day: 'numeric', month: 'short' } ) ) }
											</span>
										</td>
										<td className="sw-num">
											{ ( w.status === 'waiting' || w.status === 'notified' ) && (
												<span className="sw-inline">
													<Button variant="secondary" className="sw-button--small" busy={ busy === w.id } onClick={ () => act( w.id, post( `/admin/waitlist/${ w.id }/notify` ), __( 'Email sent.', 'slotwise' ) ) }>
														{ w.status === 'notified' ? __( 'Email again', 'slotwise' ) : __( 'Email now', 'slotwise' ) }
													</Button>
													<Button variant="danger" className="sw-button--small" disabled={ busy === w.id } onClick={ () => act( w.id, del( `/admin/waitlist/${ w.id }` ), __( 'Removed from the list.', 'slotwise' ) ) }>
														{ __( 'Remove', 'slotwise' ) }
													</Button>
												</span>
											) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					) : (
						<div className="sw-empty">
							<p>{ status === 'open' ? __( 'Nobody is waiting right now.', 'slotwise' ) : __( 'Nothing here yet.', 'slotwise' ) }</p>
						</div>
					) }
				</div>
			) }
		</div>
	);
}
