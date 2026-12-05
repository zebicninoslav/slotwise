/**
 * Settings → Emails: edit the wording of every email with a live preview,
 * and see what was sent.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResource } from '../shared/hooks';
import { get, post, put, del, errorMessage } from '../shared/api';
import { Button, Field, Spinner, ErrorBox } from '../shared/ui';
import { Toggle } from './common';
import { formatDate } from '../shared/format';

const GROUPS = () => [
	[ 'booking', __( 'Bookings', 'slotwise' ) ],
	[ 'self', __( 'Customer changes', 'slotwise' ) ],
	[ 'reminders', __( 'Reminders', 'slotwise' ) ],
	[ 'waitlist', __( 'Waiting list', 'slotwise' ) ],
	[ 'team', __( 'To you and your staff', 'slotwise' ) ],
];

export default function Emails( { ctx } ) {
	const [ view, setView ] = useState( 'templates' );
	return (
		<div className="sw-stack">
			<div className="sw-segment" role="group" aria-label={ __( 'Show', 'slotwise' ) }>
				<button type="button" aria-pressed={ view === 'templates' } onClick={ () => setView( 'templates' ) }>
					{ __( 'Templates', 'slotwise' ) }
				</button>
				<button type="button" aria-pressed={ view === 'log' } onClick={ () => setView( 'log' ) }>
					{ __( 'Sent emails', 'slotwise' ) }
				</button>
			</div>
			{ view === 'templates' ? <Templates ctx={ ctx } /> : <Log /> }
		</div>
	);
}

function Templates( { ctx } ) {
	const { data, error, reload } = useResource( '/admin/emails' );
	const [ key, setKey ] = useState( 'booking_confirmed' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	const tpl = data.templates.find( ( t ) => t.key === key ) || data.templates[ 0 ];
	return (
		<div className="sw-mail">
			<nav className="sw-card sw-mail__list" aria-label={ __( 'Emails', 'slotwise' ) }>
				{ GROUPS().map( ( [ g, label ] ) => (
					<div key={ g } className="sw-mail__group">
						<span className="sw-mail__group-title">{ label }</span>
						{ data.templates
							.filter( ( t ) => t.group === g )
							.map( ( t ) => (
								<button key={ t.key } type="button" className="sw-mail__item" aria-current={ t.key === tpl.key ? 'true' : undefined } onClick={ () => setKey( t.key ) }>
									<span className={ `sw-dot ${ t.enabled ? 'is-on' : '' }` } aria-hidden="true" />
									<span className="sw-grow">{ t.label }</span>
									{ ! t.enabled && <small className="sw-muted">{ __( 'off', 'slotwise' ) }</small> }
									{ t.custom && <small className="sw-mail__edited">{ __( 'edited', 'slotwise' ) }</small> }
								</button>
							) ) }
					</div>
				) ) }
			</nav>
			<Editor key={ tpl.key } tpl={ tpl } placeholders={ data.placeholders } sendTo={ data.sendTo } ctx={ ctx } onSaved={ () => reload( true ) } />
		</div>
	);
}

function Editor( { tpl, placeholders, sendTo, ctx, onSaved } ) {
	const [ subject, setSubject ] = useState( tpl.subject );
	const [ body, setBody ] = useState( tpl.body );
	const [ enabled, setEnabled ] = useState( tpl.enabled );
	const [ busy, setBusy ] = useState( '' );
	const [ preview, setPreview ] = useState( null );
	const [ previewError, setPreviewError ] = useState( '' );
	const area = useRef();
	const caret = useRef( null );
	const ticket = useRef( 0 );
	const dirty = subject !== tpl.subject || body !== tpl.body || enabled !== tpl.enabled;

	// Live preview, a moment after typing stops.
	useEffect( () => {
		const t = ++ticket.current;
		const timer = setTimeout( () => {
			post( `/admin/emails/${ tpl.key }/preview`, { subject, body } )
				.then( ( r ) => t === ticket.current && ( setPreview( r ), setPreviewError( '' ) ) )
				.catch( ( e ) => t === ticket.current && setPreviewError( errorMessage( e ) ) );
		}, 350 );
		return () => clearTimeout( timer );
	}, [ subject, body ] );

	const used = Object.keys( placeholders ).filter( ( p ) => tpl.defaultBody.includes( `{${ p }}` ) || tpl.defaultSubject.includes( `{${ p }}` ) );
	const shown = tpl.audience === 'team' || tpl.group === 'waitlist' || tpl.key === 'account_link' ? used : [ ...new Set( [ ...used, 'first_name', 'service', 'when', 'date', 'time', 'staff', 'location', 'ref', 'total', 'due', 'booking_link', 'account_link', 'manage_line', 'details', 'business_name' ] ) ];

	const insert = ( name ) => {
		const el = area.current;
		const token = `{${ name }}`;
		// Where the cursor was last in the message; at the end if it never was.
		const [ start, end ] = caret.current || [ body.length, body.length ];
		caret.current = [ start + token.length, start + token.length ];
		const next = body.slice( 0, start ) + token + body.slice( end );
		setBody( next );
		requestAnimationFrame( () => {
			if ( el ) {
				el.focus();
				el.setSelectionRange( start + token.length, start + token.length );
			}
		} );
	};

	const run = ( what, p, done ) => {
		setBusy( what );
		return p
			.then( done )
			.catch( ( e ) => ctx.toast( errorMessage( e ), true ) )
			.finally( () => setBusy( '' ) );
	};

	return (
		<div className="sw-stack sw-mail__editor">
			<form
				className="sw-card sw-form-card"
				onSubmit={ ( e ) => {
					e.preventDefault();
					run( 'save', put( `/admin/emails/${ tpl.key }`, { subject, body, enabled } ), () => {
						ctx.toast( __( 'Email saved.', 'slotwise' ) );
						onSaved();
					} );
				} }
			>
				<div className="sw-mail__head">
					<div>
						<h3 className="sw-card__title">{ tpl.label }</h3>
						<p className="sw-muted">{ tpl.description }</p>
					</div>
					<span className={ `sw-pill sw-pill--${ tpl.audience }` }>{ tpl.audience === 'team' ? __( 'To your team', 'slotwise' ) : __( 'To the customer', 'slotwise' ) }</span>
				</div>
				<Toggle checked={ enabled } onChange={ setEnabled } label={ __( 'Send this email', 'slotwise' ) } />
				<Field label={ __( 'Subject', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" value={ subject } onChange={ ( e ) => setSubject( e.target.value ) } /> }</Field>
				<Field label={ __( 'Message', 'slotwise' ) } hint={ __( 'Leave an empty line between paragraphs. Placeholders in braces are filled in for each booking; empty ones disappear.', 'slotwise' ) }>
					{ ( id ) => <textarea
							id={ id }
							ref={ area }
							className="sw-input sw-mail__body"
							rows="10"
							value={ body }
							onChange={ ( e ) => setBody( e.target.value ) }
							onSelect={ ( e ) => ( caret.current = [ e.target.selectionStart, e.target.selectionEnd ] ) }
						/> }
				</Field>
				<div className="sw-chips" aria-label={ __( 'Insert a placeholder', 'slotwise' ) }>
					{ shown.map( ( p ) => (
						<button key={ p } type="button" className="sw-chip" title={ placeholders[ p ] } onClick={ () => insert( p ) }>
							{ `{${ p }}` }
						</button>
					) ) }
				</div>
				<div className="sw-mail__actions">
					<Button type="submit" busy={ busy === 'save' } disabled={ ! dirty }>
						{ __( 'Save', 'slotwise' ) }
					</Button>
					<Button
						variant="secondary"
						busy={ busy === 'test' }
						onClick={ () => run( 'test', post( `/admin/emails/${ tpl.key }/test`, { subject, body } ), ( r ) => ctx.toast( sprintf( __( 'Test sent to %s.', 'slotwise' ), r.to ) ) ) }
					>
						{ sprintf( __( 'Send a test to %s', 'slotwise' ), sendTo ) }
					</Button>
					<span className="sw-grow" />
					{ ( tpl.custom || subject !== tpl.defaultSubject || body !== tpl.defaultBody ) && (
						<Button
							variant="secondary"
							busy={ busy === 'reset' }
							onClick={ () =>
								run( 'reset', del( `/admin/emails/${ tpl.key }` ), ( r ) => {
									setSubject( r.subject );
									setBody( r.body );
									ctx.toast( __( 'Back to the default wording.', 'slotwise' ) );
									onSaved();
								} )
							}
						>
							{ __( 'Reset to default', 'slotwise' ) }
						</Button>
					) }
				</div>
			</form>
			<section className="sw-card sw-mail__preview" aria-label={ __( 'Preview', 'slotwise' ) }>
				<div className="sw-mail__preview-head">
					<span className="sw-muted">{ __( 'Preview with your latest booking', 'slotwise' ) }</span>
					<strong>{ preview ? preview.subject : '…' }</strong>
				</div>
				{ previewError && <ErrorBox message={ previewError } /> }
				{ preview && <iframe title={ __( 'Email preview', 'slotwise' ) } className="sw-mail__frame" sandbox="" srcDoc={ '<!doctype html><meta charset="utf-8"><body style="margin:0;padding:24px;background:#fff">' + preview.html + '</body>' } /> }
			</section>
		</div>
	);
}

const MAIL_STATUS = {
	sent: () => __( 'Sent', 'slotwise' ),
	failed: () => __( 'Failed', 'slotwise' ),
	off: () => __( 'Switched off', 'slotwise' ),
};

export function MailStatus( { status } ) {
	return <span className={ `sw-mail-status sw-mail-status--${ status }` }>{ MAIL_STATUS[ status ] ? MAIL_STATUS[ status ]() : status }</span>;
}

function Log() {
	const { data, error, reload } = useResource( '/admin/messages' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	if ( ! data.length ) {
		return (
			<div className="sw-card sw-empty">
				<p>{ __( 'No emails yet.', 'slotwise' ) }</p>
			</div>
		);
	}
	return (
		<div className="sw-card sw-card--table">
			<table className="sw-table">
				<thead>
					<tr>
						<th>{ __( 'Sent', 'slotwise' ) }</th>
						<th>{ __( 'Email', 'slotwise' ) }</th>
						<th>{ __( 'To', 'slotwise' ) }</th>
						<th>{ __( 'Booking', 'slotwise' ) }</th>
						<th>{ __( 'Status', 'slotwise' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ data.map( ( m ) => (
						<tr key={ m.id }>
							<td className="sw-nowrap">
								{ formatDate( m.sentAt.slice( 0, 10 ), { day: 'numeric', month: 'short' } ) } { m.sentAt.slice( 11, 16 ) }
							</td>
							<td>
								<strong>{ m.label }</strong>
								<div className="sw-muted sw-small">{ m.subject }</div>
							</td>
							<td>{ m.to }</td>
							<td>{ m.ref ? <a href={ '#/bookings/' + m.bookingId }>{ m.ref }</a> : '—' }</td>
							<td>
								<MailStatus status={ m.status } />
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
