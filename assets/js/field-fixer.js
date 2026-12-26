/* Sets the quantity rule on a theme's own field (F7). Works without jQuery; the server check does not need this. */
( function () {
	const rule = window.perfqrRule;
	const form = document.querySelector( 'form.cart' );
	const field = form && form.querySelector( 'input[name="quantity"]' );
	if ( ! rule || ! field ) {
		return;
	}

	function apply( min, max, step ) {
		field.setAttribute( 'min', min );
		field.setAttribute( 'step', step );
		if ( max ) {
			field.setAttribute( 'max', max );
		} else {
			field.removeAttribute( 'max' );
		}
		if ( Number( field.value ) < min ) {
			field.value = min;
		}
	}

	function reset() {
		apply( rule.min, rule.max, rule.step );
	}

	reset();

	if ( window.jQuery ) {
		window
			.jQuery( form )
			.on( 'found_variation', function ( event, variation ) {
				apply(
					variation.min_qty || 1,
					variation.max_qty,
					variation.perfqr_step || 1
				);
			} )
			.on( 'reset_data', reset );
	}
} )();
