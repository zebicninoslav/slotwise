import { useEffect, useRef, useState, createPortal } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export function Button( { variant = 'primary', busy, className = '', children, ...props } ) {
	return (
		<button
			type="button"
			className={ `sw-button sw-button--${ variant } ${ busy ? 'is-busy' : '' } ${ className }` }
			disabled={ busy || props.disabled }
			{ ...props }
		>
			{ children }
		</button>
	);
}

export function Field( { label, hint, children } ) {
	const id = useRef( 'sw-f-' + Math.random().toString( 36 ).slice( 2, 8 ) ).current;
	const child = typeof children === 'function' ? children( id ) : children;
	return (
		<div className="sw-field">
			<label className="sw-field__label" htmlFor={ id }>
				{ label }
			</label>
			{ child }
			{ hint && <span className="sw-field__hint">{ hint }</span> }
		</div>
	);
}

export const Spinner = () => (
	<div className="sw-loading" role="status">
		<span className="sw-spinner" />
		<span className="sw-sr">{ __( 'Loading…', 'slotwise' ) }</span>
	</div>
);

export function ErrorBox( { message, onRetry, retryLabel } ) {
	return (
		<div className="sw-error" role="alert">
			<span>{ message }</span>
			{ onRetry && (
				<Button variant="secondary" onClick={ onRetry }>
					{ retryLabel || __( 'Try again', 'slotwise' ) }
				</Button>
			) }
		</div>
	);
}

/**
 * Modal dialog: focus moves in, Tab stays inside, Escape and the backdrop close
 * it, focus goes back where it was.
 */
export function Dialog( { title, onClose, children, footer, wide, drawer, subtitle } ) {
	const ref = useRef();
	useEffect( () => {
		const previous = document.activeElement;
		const box = ref.current;
		const focusable = () =>
			[ ...box.querySelectorAll( 'button,[href],input,select,textarea,[tabindex]:not([tabindex="-1"])' ) ].filter( ( el ) => ! el.disabled );
		( box.querySelector( 'input,select,textarea' ) || focusable()[ 0 ] || box ).focus();
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
			}
			if ( e.key === 'Tab' ) {
				const items = focusable();
				if ( ! items.length ) {
					return;
				}
				const first = items[ 0 ];
				const last = items[ items.length - 1 ];
				if ( e.shiftKey && document.activeElement === first ) {
					e.preventDefault();
					last.focus();
				} else if ( ! e.shiftKey && document.activeElement === last ) {
					e.preventDefault();
					first.focus();
				}
			}
		};
		document.addEventListener( 'keydown', onKey );
		document.body.classList.add( 'sw-dialog-open' );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.body.classList.remove( 'sw-dialog-open' );
			if ( previous && previous.focus ) {
				previous.focus();
			}
		};
	}, [] );

	return createPortal(
		<div className={ `sw-backdrop ${ drawer ? 'sw-backdrop--drawer' : '' }` } onMouseDown={ ( e ) => e.target === e.currentTarget && onClose() }>
			<div className={ `sw-dialog ${ wide ? 'sw-dialog--wide' : '' } ${ drawer ? 'sw-dialog--drawer' : '' }` } role="dialog" aria-modal="true" aria-labelledby="sw-dialog-title" ref={ ref } tabIndex="-1">
				<div className="sw-dialog__header">
					<div>
						<h2 id="sw-dialog-title" className="sw-dialog__title">
							{ title }
						</h2>
						{ subtitle && <div className="sw-dialog__subtitle">{ subtitle }</div> }
					</div>
					<button type="button" className="sw-icon-button" onClick={ onClose } aria-label={ __( 'Close', 'slotwise' ) }>
						×
					</button>
				</div>
				<div className="sw-dialog__body">{ children }</div>
				{ footer && <div className="sw-dialog__footer">{ footer }</div> }
			</div>
		</div>,
		document.body
	);
}

/** Small toast for "Saved" style messages. */
export function useToast() {
	const [ toast, setToast ] = useState( null );
	useEffect( () => {
		if ( ! toast ) {
			return;
		}
		const t = setTimeout( () => setToast( null ), 3500 );
		return () => clearTimeout( t );
	}, [ toast ] );
	const node = toast ? (
		<div className={ `sw-toast ${ toast.error ? 'sw-toast--error' : '' }` } role="status">
			{ toast.message }
		</div>
	) : null;
	return [ node, ( message, error ) => setToast( { message, error } ) ];
}
