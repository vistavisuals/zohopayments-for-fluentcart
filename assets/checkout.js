/**
 * Zoho Payments for FluentCart — Checkout Integration
 *
 * Unminified source code for assets/checkout.min.js.
 */
( () => {
	'use strict';

	let currentLoader = window.zpfc_payment_loader || null;
	let submitButtonText = '';
	let isOpening = false;

	const getData = () => window.fct_zoho_payments_data || {};

	const getAjaxUrl = () =>
		window.fluentcart_checkout_vars?.ajaxurl || '/wp-admin/admin-ajax.php';

	const translate = ( text ) => getData().translations?.[ text ] || text;

	const escapeHtml = ( value ) =>
		String( value ).replace( /[&<>"']/g, ( ch ) => ( {
			'&': '&amp;',
			'<': '&lt;',
			'>': '&gt;',
			'"': '&quot;',
			"'": '&#39;',
		} )[ ch ] );

	const getSafeRedirectUrl = ( rawUrl ) => {
		if ( ! rawUrl || typeof rawUrl !== 'string' ) {
			return null;
		}
		try {
			const parsed = new URL( rawUrl, window.location.origin );
			if (
				( parsed.protocol === 'https:' || parsed.protocol === 'http:' ) &&
				parsed.origin === window.location.origin
			) {
				return parsed.href;
			}
		} catch ( _ ) {
			return null;
		}
		return null;
	};

	const getButtonText = () => {
		if ( submitButtonText ) {
			return submitButtonText;
		}
		const raw = window.fluentcart_checkout_vars?.submit_button;
		if ( typeof raw === 'string' && raw.trim() ) {
			return raw.trim();
		}
		return raw?.text || translate( 'Place Order' );
	};

	const postForm = async ( url, payload ) => {
		const response = await fetch( url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			credentials: 'same-origin',
			body: new URLSearchParams( payload ),
		} );
		try {
			return await response.json();
		} catch ( _ ) {
			throw new Error( translate( 'Invalid server response' ) );
		}
	};

	const resetCheckout = ( loader, message = '', type = 'error' ) => {
		const activeLoader = loader || currentLoader || window.zpfc_payment_loader;
		const btnText = getButtonText();

		try {
			activeLoader?.changeLoaderStatus?.( '' );
		} catch ( _ ) {}
		try {
			activeLoader?.hideLoader?.();
		} catch ( _ ) {}
		try {
			activeLoader?.showCheckoutButton?.();
		} catch ( _ ) {}
		try {
			activeLoader?.enableCheckoutButton?.( btnText );
		} catch ( _ ) {}

		try {
			document
				.querySelectorAll(
					'.fct-checkout-modal-loader,.fct-loading-wrapper,.fct-checkout-loader,.fluent-cart-checkout-loader,.fct-loader,[data-fct-loader],.el-loading-mask,.fluent-cart-loading,#fct_loading_payment_processor'
				)
				.forEach( ( el ) => {
					el.style.display = 'none';
					el.setAttribute( 'aria-hidden', 'true' );
				} );

			document
				.querySelectorAll( '.fct-loading,.loading,.fct-processing,.is-loading' )
				.forEach( ( el ) =>
					el.classList.remove(
						'fct-loading',
						'loading',
						'fct-processing',
						'is-loading'
					)
				);

			document
				.querySelectorAll(
					'.fct-checkout-button,[data-fct-submit-button],.fct-checkout-btn,button[type="submit"]'
				)
				.forEach( ( btn ) => {
					btn.disabled = false;
					btn.classList.remove(
						'disabled',
						'fct-btn-loading',
						'loading',
						'is-loading'
					);
					btn.style.pointerEvents = 'auto';
					if (
						! btn.innerText?.trim() ||
						btn.innerText.toLowerCase().includes( 'processing' )
					) {
						btn.innerText = btnText;
					}
				} );
		} catch ( _ ) {}

		if ( message ) {
			try {
				(
					window.fluentCart?.toast ||
					window.fluentcart?.toast ||
					window.FluentCart?.toast
				)?.( { type, message } );
			} catch ( _ ) {}
		}
	};

	const pollPaymentStatus = async ( responseData ) => {
		try {
			const status = await postForm( responseData.ajax_url || getAjaxUrl(), {
				action: 'zpfc_payment_status',
				transaction_id: responseData.transaction_uuid || '',
				_ajax_nonce: responseData.nonce || getData().confirm_nonce || '',
			} );
			if (
				status?.success &&
				status.data?.transaction_status === 'succeeded' &&
				status.data?.redirect_url
			) {
				return getSafeRedirectUrl( status.data.redirect_url );
			}
		} catch ( _ ) {}
		return null;
	};

	const svgIcon = ( innerPaths ) =>
		'<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' +
		innerPaths +
		'</svg>';

	const renderPaymentMethods = ( container ) => {
		if ( ! container || container.dataset.hasCustomContent === 'true' ) {
			return;
		}
		container.dataset.hasCustomContent = 'true';

		const isUS = getData().edition === 'com' || getData().domain === 'US';
		const upiIconUrl = getData().upi_icon;

		const icons = {
			card: svgIcon(
				'<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>'
			),
			upi: upiIconUrl
				? '<img src="' +
				  escapeHtml( upiIconUrl ) +
				  '" alt="' +
				  escapeHtml( translate( 'UPI' ) ) +
				  '" width="24" height="24" style="display:block;width:24px;height:24px">'
				: svgIcon(
						'<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>'
				  ),
			bank: svgIcon(
				'<path d="M3 21h18M3 10h18M5 6l7-3 7 3M4 10v11M20 10v11M8 14v3M12 14v3M16 14v3"/>'
			),
			wallet: svgIcon(
				'<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4M3 5v14a2 2 0 0 0 2 2h16v-5M18 12a2 2 0 0 0 0 4h4v-4Z"/>'
			),
		};

		const methods = isUS
			? [
					[ translate( 'Cards' ), icons.card ],
					[ translate( 'Bank Transfer (ACH)' ), icons.bank ],
			  ]
			: [
					[ translate( 'UPI' ), icons.upi ],
					[ translate( 'Cards' ), icons.card ],
					[ translate( 'Net Banking' ), icons.bank ],
					[ translate( 'Wallets' ), icons.wallet ],
			  ];

		const itemsHtml = methods
			.map( ( [ label, icon ] ) => {
				const safeLabel = escapeHtml( label );
				return (
					'<div class="zpfc-mi" title="' +
					safeLabel +
					'"><span class="zpfc-ic">' +
					icon +
					'</span><span class="zpfc-nm">' +
					safeLabel +
					'</span></div>'
				);
			} )
			.join( '' );

		container.innerHTML =
			'<div class="zpfc-ec">' +
			'<p class="zpfc-es">' +
			escapeHtml( translate( 'Available payment methods' ) ) +
			'</p>' +
			'<div class="zpfc-em">' +
			itemsHtml +
			'</div>' +
			'<style>' +
			'.zpfc-ec{padding:14px 16px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;margin:8px 0 12px;box-sizing:border-box}' +
			'.zpfc-es{margin:0 0 10px;text-align:center;font-size:12px;color:#64748b;font-weight:500}' +
			'.zpfc-em{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}' +
			'.zpfc-mi{display:flex;flex-direction:column;align-items:center;padding:8px 14px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;min-width:68px;transition:.2s;box-sizing:border-box}' +
			'.zpfc-mi:hover{border-color:#226db4;box-shadow:0 2px 8px rgba(34,109,180,.12)}' +
			'.zpfc-ic{color:#226db4;margin-bottom:4px;height:24px;display:flex;align-items:center}' +
			'.zpfc-nm{font-size:11px;font-weight:500;color:#334155}' +
			'</style>' +
			'</div>';
	};

	window.addEventListener( 'fluent_cart_load_payments_zoho_payments', ( event ) => {
		const detail = event?.detail || {};
		const loader = detail.paymentLoader || detail.loader;
		if ( loader ) {
			currentLoader = loader;
			window.zpfc_payment_loader = loader;
		}

		const btnVar = window.fluentcart_checkout_vars?.submit_button;
		if ( typeof btnVar === 'string' && btnVar.trim() ) {
			submitButtonText = btnVar.trim();
		} else if ( btnVar?.text ) {
			submitButtonText = btnVar.text;
		}

		const container = document.querySelector(
			'.fluent-cart-checkout_embed_payment_container_zoho_payments'
		);

		const finish = () => {
			renderPaymentMethods( container );
			loader?.enableCheckoutButton?.( getButtonText() );
		};

		if ( detail.paymentInfoUrl ) {
			fetch( detail.paymentInfoUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': detail.nonce || '',
				},
				credentials: 'same-origin',
			} )
				.then( async ( res ) => {
					const json = await res.json().catch( () => ( {} ) );
					if ( json?.status === 'failed' ) {
						if ( container ) {
							container.innerHTML =
								'<div style="color:#ef4444;background:#fef2f2;border:1px solid #fecaca;padding:10px 14px;border-radius:6px;font-size:13px;margin:8px 0">' +
								escapeHtml(
									json.message ||
										translate( 'An error occurred while loading Zoho Payments.' )
								) +
								'</div>';
						}
						loader?.hideLoader?.();
						return;
					}
					finish();
				} )
				.catch( finish );
		} else {
			finish();
		}
	} );

	window.addEventListener(
		'fluent_cart_payment_next_action_zoho_payments',
		async ( event ) => {
			if ( isOpening ) {
				return;
			}
			isOpening = true;

			let responseData = event.detail?.response || {};
			const loader =
				event.detail?.paymentLoader ||
				event.detail?.loader ||
				currentLoader ||
				window.zpfc_payment_loader;

			if ( loader ) {
				currentLoader = loader;
				window.zpfc_payment_loader = loader;
			}
			if ( responseData.response?.payments_session_id ) {
				responseData = responseData.response;
			}

			const sessionId =
				responseData.payments_session_id || responseData.payment_session_id;
			const amount = responseData.amount;
			const domain = responseData.domain || getData().domain || 'IN';
			const currency =
				responseData.currency_code || ( domain === 'US' ? 'USD' : 'INR' );
			const symbol =
				responseData.currency_symbol || ( currency === 'USD' ? '$' : '₹' );

			if ( ! sessionId || amount == null ) {
				isOpening = false;
				return resetCheckout(
					loader,
					translate( 'Zoho Payments session was not initialized.' )
				);
			}

			const formattedAmount =
				typeof amount === 'number' ? amount.toFixed( 2 ) : String( amount );

			if (
				! formattedAmount ||
				! isFinite( +formattedAmount ) ||
				+formattedAmount <= 0
			) {
				isOpening = false;
				return resetCheckout(
					loader,
					translate( 'Zoho Payments received an invalid amount.' )
				);
			}

			for ( let i = 0; i < 30 && ! window.ZPayments; i++ ) {
				await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
			}

			if ( ! window.ZPayments ) {
				isOpening = false;
				return resetCheckout(
					loader,
					translate( 'Zoho Payments checkout widget failed to load. Please refresh the page.' )
				);
			}

			let widget;
			try {
				widget = new window.ZPayments( {
					account_id: responseData.account_id || getData().account_id,
					domain,
					otherOptions: {
						api_key: responseData.api_key || getData().api_key,
						...( responseData.test_mode ? { is_test_mode: true } : {} ),
					},
				} );
			} catch ( _ ) {
				isOpening = false;
				return resetCheckout(
					loader,
					translate( 'Unable to initialize Zoho Payments checkout.' )
				);
			}

			try {
				try {
					loader?.changeLoaderStatus?.(
						translate( 'Payment Modal is opening...' )
					);
				} catch ( _ ) {}

				const options = {
					payments_session_id: sessionId,
					payment_session_id: sessionId,
					amount: formattedAmount,
					currency_code: currency,
					currency_symbol: symbol,
					description: responseData.description || '',
					reference_number: responseData.reference_number || '',
				};

				if (
					responseData.address &&
					( responseData.address.name ||
						responseData.address.email ||
						responseData.address.phone )
				) {
					options.address = responseData.address;
				}

				const result = await widget.requestPaymentMethod( options );
				try {
					await widget.close();
				} catch ( _ ) {}

				const status = String(
					result?.status || result?.payment_status || ''
				).toLowerCase();
				const isClosed =
					result?.code === 'widget_closed' ||
					[ 'closed', 'canceled', 'cancelled' ].includes( status );
				const paymentId =
					result?.payment_id ||
					result?.payment?.payment_id ||
					result?.payments?.[ 0 ]?.payment_id ||
					'';
				const signature =
					result?.signature || result?.payment?.signature || '';

				if (
					! isClosed &&
					( paymentId ||
						status === 'succeeded' ||
						status === 'success' ||
						result?.payments_session_id ||
						result?.payment_session_id )
				) {
					try {
						loader?.changeLoaderStatus?.(
							translate( 'Processing payment...' )
						);
						const confirmed = await postForm(
							responseData.ajax_url || getAjaxUrl(),
							{
								action: 'zpfc_confirm_payment',
								transaction_id: responseData.transaction_uuid || '',
								payment_id: paymentId,
								signature,
								session_id: sessionId,
								_ajax_nonce: responseData.nonce || getData().confirm_nonce || '',
							}
						);
						const safeUrl = confirmed?.success
							? getSafeRedirectUrl( confirmed.data?.redirect_url )
							: null;
						if ( safeUrl ) {
							try {
								loader?.hideLoader?.();
							} catch ( _ ) {}
							window.location.assign( safeUrl );
							return;
						}
					} catch ( _ ) {}
				}

				if ( isClosed ) {
					resetCheckout(
						loader,
						translate( 'Payment was canceled. You can try again when ready.' ),
						'info'
					);
					return;
				}

				const redirectUrl = await pollPaymentStatus( responseData );
				if ( redirectUrl ) {
					try {
						loader?.hideLoader?.();
					} catch ( _ ) {}
					window.location.assign( redirectUrl );
					return;
				}

				resetCheckout(
					loader,
					translate( 'Payment is processing. Please check your order status or try again.' ),
					'info'
				);
			} catch ( err ) {
				try {
					await widget?.close();
				} catch ( _ ) {}
				const errText = String(
					err?.message || err?.error || err?.code || err || ''
				).toLowerCase();
				const isCancel =
					err?.code === 'widget_closed' ||
					errText.includes( 'closed' ) ||
					errText.includes( 'cancel' ) ||
					errText.includes( 'user_cancelled' );
				resetCheckout(
					loader,
					isCancel
						? translate( 'Payment was canceled. You can try again when ready.' )
						: err?.message || translate( 'Payment failed. Please try again.' ),
					isCancel ? 'info' : 'error'
				);
			} finally {
				isOpening = false;
			}
		}
	);
} )();
