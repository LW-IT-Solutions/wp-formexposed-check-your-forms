/* formexposed - check your forms: filters, sorts and exports the table, shows the key while typing and asks
   before the key is removed. Runs only on the page of the extension and sends nothing anywhere; the only
   things it keeps are the chosen sort order (in this browser) and the filter in the address (#fxm-filter-…). */
( function () {
	'use strict';
	var text = window.formexposedMainwp || {};
	var wrap = document.querySelector( '.fxm-wrap' );
	if ( ! wrap ) {
		return;
	}
	wrap.classList.add( 'fxm-js' );
	var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var input = document.getElementById( 'fxm-key' );

	function el( tag, className, content ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== content ) {
			node.textContent = content;
		}
		return node;
	}
	function icon( name ) {
		var node = el( 'span', 'dashicons ' + name );
		node.setAttribute( 'aria-hidden', 'true' );
		return node;
	}

	/* Links to the key field ("Enter the API key", "Go to the API key") also put the cursor into it. */
	Array.prototype.forEach.call( wrap.querySelectorAll( '[data-fxm-focus-key]' ), function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			if ( ! input ) {
				return;
			}
			event.preventDefault();
			input.scrollIntoView( { behavior: still ? 'auto' : 'smooth', block: 'center' } );
			input.focus( { preventScroll: true } );
		} );
	} );

	/* Filter by the summary tiles and the search field. */
	var tiles = wrap.querySelectorAll( '[data-fxm-filter]' );
	var rows = wrap.querySelectorAll( 'tr[data-fxm-level]' );
	var shown = wrap.querySelector( '[data-fxm-shown]' );
	var current = 'all';
	var term = '';
	var noMatch = null;
	var said = 0;
	// Marks the search term in the site name and host name of a row (text nodes only).
	function mark( row ) {
		Array.prototype.forEach.call( row.querySelectorAll( '.fxm-site-name, .fxm-site .fxm-host' ), function ( node ) {
			var plain = node.getAttribute( 'data-fxm-plain' );
			if ( null === plain ) {
				plain = node.textContent;
				node.setAttribute( 'data-fxm-plain', plain );
			}
			var at = term ? plain.toLowerCase().indexOf( term ) : -1;
			node.textContent = '';
			if ( at < 0 ) {
				node.textContent = plain;
				return;
			}
			node.appendChild( document.createTextNode( plain.slice( 0, at ) ) );
			node.appendChild( el( 'mark', 'fxm-hit', plain.slice( at, at + term.length ) ) );
			node.appendChild( document.createTextNode( plain.slice( at + term.length ) ) );
		} );
	}
	// Search covers the site name, host name, workspace, rating and monitoring.
	function words( row ) {
		return [ 'name', 'host', 'space', 'label', 'monitoring' ].map( function ( key ) {
			return row.getAttribute( 'data-fxm-' + key ) || '';
		} ).join( ' ' ).toLowerCase();
	}
	function filter( level, quiet ) {
		var n = 0;
		if ( 'all' !== level && ! wrap.querySelector( '[data-fxm-filter="' + level + '"]' ) ) {
			level = 'all';
		}
		current = level;
		rows.forEach( function ( row ) {
			var show = ( 'all' === level || row.getAttribute( 'data-fxm-level' ) === level ) && ( ! term || words( row ).indexOf( term ) >= 0 );
			row.hidden = ! show;
			n += show ? 1 : 0;
			mark( row );
		} );
		if ( noMatch ) {
			noMatch.hidden = n > 0;
		}
		tiles.forEach( function ( tile ) {
			tile.setAttribute( 'aria-pressed', tile.getAttribute( 'data-fxm-filter' ) === level ? 'true' : 'false' );
		} );
		if ( shown && text.shown ) {
			// The status is a live region: while typing it is said once, after a short pause.
			window.clearTimeout( said );
			var sentence = text.shown.replace( '%1$d', String( n ) ).replace( '%2$d', String( rows.length ) );
			if ( quiet ) {
				shown.textContent = sentence;
			} else {
				said = window.setTimeout( function () {
					shown.textContent = sentence;
				}, 400 );
			}
		}
	}
	// The chosen tile stays in the address, so a reload or a shared link shows the same rows.
	function remember( level ) {
		if ( window.history && window.history.replaceState ) {
			var url = window.location.href.split( '#' )[ 0 ] + ( 'all' === level ? '' : '#fxm-filter-' + level );
			window.history.replaceState( null, '', url );
		}
	}
	tiles.forEach( function ( tile ) {
		tile.addEventListener( 'click', function () {
			var level = tile.getAttribute( 'data-fxm-filter' );
			level = 'true' === tile.getAttribute( 'aria-pressed' ) && 'all' !== level ? 'all' : level;
			filter( level );
			remember( level );
		} );
	} );
	if ( rows.length ) {
		// A link from the MainWP widget ends with #fxm-filter-exposed and so on.
		var start = /^#fxm-filter-([a-z_]+)$/.exec( window.location.hash || '' );
		filter( start ? start[ 1 ] : 'all', true );
	}

	/* Show or hide the key, say whether its form is right, and show that the check is running. */
	var format = document.getElementById( 'fxm-key-format' );
	var form = wrap.querySelector( '[data-fxm-key-form]' );
	var remove = wrap.querySelector( '[data-fxm-remove]' );
	var save = wrap.querySelector( '[data-fxm-save]' );
	var saveText = save ? save.textContent : '';
	function keyOk( value ) {
		return /^fxk_[a-f0-9]{40}$/.test( value.trim().toLowerCase() );
	}
	function sayFormat() {
		var value = input.value.trim();
		if ( ! format ) {
			return;
		}
		if ( '' === value ) {
			format.textContent = '';
			format.className = 'fxm-key-format';
			input.removeAttribute( 'aria-invalid' );
			return;
		}
		var ok = keyOk( value );
		format.textContent = ok ? text.formOk : text.format;
		format.className = 'fxm-key-format ' + ( ok ? 'is-good' : 'is-bad' );
		if ( ok ) {
			input.removeAttribute( 'aria-invalid' );
		} else {
			input.setAttribute( 'aria-invalid', 'true' );
		}
	}
	if ( input && input.parentNode ) {
		var toggle = el( 'button', 'button fxm-key-toggle' );
		toggle.type = 'button';
		toggle.setAttribute( 'aria-controls', 'fxm-key' );
		toggle.setAttribute( 'aria-pressed', 'false' );
		toggle.setAttribute( 'aria-label', text.show || '' );
		toggle.title = text.show || '';
		var eye = icon( 'dashicons-visibility' );
		toggle.appendChild( eye );
		input.parentNode.appendChild( toggle );
		toggle.addEventListener( 'click', function () {
			var visible = 'password' === input.type;
			input.type = visible ? 'text' : 'password';
			toggle.setAttribute( 'aria-pressed', visible ? 'true' : 'false' );
			toggle.setAttribute( 'aria-label', visible ? text.hide : text.show );
			toggle.title = visible ? text.hide : text.show;
			eye.className = 'dashicons ' + ( visible ? 'dashicons-hidden' : 'dashicons-visibility' );
		} );
		input.addEventListener( 'input', sayFormat );
	}
	var confirmed = false;
	if ( form && input ) {
		form.addEventListener( 'submit', function ( event ) {
			var by = event.submitter || document.activeElement;
			if ( remove && by === remove ) {
				return;
			}
			var value = input.value.trim();
			if ( '' !== value && ! keyOk( value ) ) {
				// Wrong format: stay on the page and say why, instead of a round trip to the server.
				event.preventDefault();
				sayFormat();
				input.focus();
				return;
			}
			if ( save && '' !== value ) {
				window.setTimeout( function () {
					save.disabled = true;
				}, 0 );
				save.setAttribute( 'aria-busy', 'true' );
				save.textContent = text.checking || saveText;
			}
		} );
	}

	/* "Refresh now": the button shows that the list is being fetched. */
	var refreshButton = wrap.querySelector( '[data-fxm-refresh]' );
	var refreshLabel = refreshButton ? refreshButton.querySelector( '.fxm-refresh-text' ) : null;
	var refreshText = refreshLabel ? refreshLabel.textContent : '';
	if ( refreshButton && refreshButton.form ) {
		refreshButton.form.addEventListener( 'submit', function () {
			window.setTimeout( function () {
				refreshButton.disabled = true;
			}, 0 );
			refreshButton.setAttribute( 'aria-busy', 'true' );
			refreshButton.classList.add( 'is-busy' );
			if ( refreshLabel && text.refreshing ) {
				refreshLabel.textContent = text.refreshing;
			}
		} );
	}
	// Back to this page from the browser cache: the buttons work again.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( ! event.persisted ) {
			return;
		}
		if ( save ) {
			save.disabled = false;
			save.removeAttribute( 'aria-busy' );
			save.textContent = saveText;
		}
		if ( refreshButton ) {
			refreshButton.disabled = false;
			refreshButton.removeAttribute( 'aria-busy' );
			refreshButton.classList.remove( 'is-busy' );
			if ( refreshLabel ) {
				refreshLabel.textContent = refreshText;
			}
		}
	} );

	/* Count-up of the key figures (not with reduced motion). */
	var numbers = window.Intl && Intl.NumberFormat ? new Intl.NumberFormat( document.documentElement.lang || undefined ) : null;
	if ( ! still && window.requestAnimationFrame ) {
		Array.prototype.forEach.call( wrap.querySelectorAll( '[data-fxm-count]' ), function ( node ) {
			var target = parseInt( node.getAttribute( 'data-fxm-count' ), 10 );
			var final = node.textContent;
			if ( ! target || target < 10 ) {
				return;
			}
			var begin = null;
			function step( now ) {
				begin = begin || now;
				var p = Math.min( 1, ( now - begin ) / 800 );
				var v = Math.round( target * ( 1 - Math.pow( 1 - p, 3 ) ) );
				node.textContent = p < 1 ? ( numbers ? numbers.format( v ) : String( v ) ) : final;
				if ( p < 1 ) {
					window.requestAnimationFrame( step );
				}
			}
			node.textContent = '0';
			window.requestAnimationFrame( step );
		} );
	}

	var toolbar = wrap.querySelector( '.fxm-toolbar' );
	var table = wrap.querySelector( '.fxm-table' );
	var live = el( 'span', 'screen-reader-text' );
	live.setAttribute( 'aria-live', 'polite' );
	wrap.appendChild( live );
	if ( toolbar && table && rows.length ) {
		// Search with "/" as shortcut.
		var label = el( 'label', 'fxm-search' );
		var search = el( 'input' );
		search.type = 'search';
		search.placeholder = text.search || '';
		search.setAttribute( 'aria-label', text.search || '' );
		search.setAttribute( 'aria-keyshortcuts', '/' );
		search.autocomplete = 'off';
		var kbd = el( 'kbd', 'fxm-kbd', '/' );
		kbd.setAttribute( 'aria-hidden', 'true' );
		label.appendChild( icon( 'dashicons-search' ) );
		label.appendChild( search );
		label.appendChild( kbd );
		toolbar.insertBefore( label, toolbar.firstChild );
		noMatch = el( 'p', 'fxm-nomatch', text.noMatch || '' );
		noMatch.hidden = true;
		table.parentNode.parentNode.insertBefore( noMatch, table.parentNode.nextSibling );
		search.addEventListener( 'input', function () {
			term = search.value.trim().toLowerCase();
			filter( current );
		} );
		search.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && search.value ) {
				event.preventDefault();
				search.value = '';
				term = '';
				filter( current );
			}
		} );
		document.addEventListener( 'keydown', function ( event ) {
			var target = event.target || {};
			if ( '/' === event.key && ! event.ctrlKey && ! event.metaKey && ! event.altKey && ! /^(INPUT|TEXTAREA|SELECT)$/.test( target.tagName || '' ) && ! target.isContentEditable && ! document.querySelector( 'dialog[open]' ) ) {
				event.preventDefault();
				search.focus();
			}
		} );

		// Sorting by a click on a column heading, or with the list on phones (where the headings are hidden).
		var tbody = table.tBodies[ 0 ];
		var keys = [ 'name', 'score', 'time', 'problems', 'bots' ];
		var heads = table.tHead.rows[ 0 ].cells;
		var store = null;
		try {
			store = window.localStorage;
		} catch ( e ) {
			store = null;
		}
		var picker = el( 'select', 'fxm-sort-select' );
		picker.setAttribute( 'aria-label', text.sortLabel || '' );
		picker.appendChild( el( 'option', '', text.sortLabel || '' ) ).value = '';
		function nameOf( index ) {
			return heads[ index ].getAttribute( 'data-fxm-sortlabel' ) || heads[ index ].getAttribute( 'data-fxm-title' ) || heads[ index ].textContent.trim();
		}
		function sortBy( index, down, announce ) {
			var key = keys[ index ];
			Array.prototype.forEach.call( heads, function ( other ) {
				other.removeAttribute( 'aria-sort' );
			} );
			heads[ index ].setAttribute( 'aria-sort', down ? 'descending' : 'ascending' );
			var list = Array.prototype.slice.call( tbody.querySelectorAll( 'tr[data-fxm-level]' ) );
			list.sort( function ( a, b ) {
				var x = a.getAttribute( 'data-fxm-' + key ) || '';
				var y = b.getAttribute( 'data-fxm-' + key ) || '';
				if ( 'name' === key ) {
					return ( down ? -1 : 1 ) * x.localeCompare( y );
				}
				if ( '' === x || '' === y ) {
					return '' === x ? ( '' === y ? 0 : 1 ) : -1; // rows without a value stay at the end
				}
				return ( down ? -1 : 1 ) * ( parseFloat( x ) - parseFloat( y ) );
			} );
			list.forEach( function ( row ) {
				tbody.appendChild( row );
			} );
			picker.value = key + ( down ? ':desc' : ':asc' );
			if ( store ) {
				try {
					store.setItem( 'formexposedMainwpSort', picker.value );
				} catch ( e ) {
					// Storage full or switched off: the order is just not kept.
				}
			}
			if ( announce ) {
				live.textContent = ( ( down ? text.sortedDesc : text.sortedAsc ) || '%s' ).replace( '%s', nameOf( index ) );
			}
		}
		Array.prototype.forEach.call( heads, function ( th, index ) {
			var key = keys[ index ];
			if ( ! key ) {
				return;
			}
			var title = th.textContent.trim();
			th.setAttribute( 'data-fxm-title', title );
			var button = el( 'button', 'fxm-sort', title );
			button.type = 'button';
			button.setAttribute( 'aria-label', ( text.sortBy || '%s' ).replace( '%s', nameOf( index ) ) );
			var arrow = el( 'span', 'fxm-sort-arrow' );
			arrow.setAttribute( 'aria-hidden', 'true' );
			button.appendChild( arrow );
			th.textContent = '';
			th.appendChild( button );
			button.addEventListener( 'click', function () {
				var now = th.getAttribute( 'aria-sort' );
				var down = now ? 'ascending' === now : 'name' !== key;
				sortBy( index, down, true );
			} );
			[ 'asc', 'desc' ].forEach( function ( dir ) {
				var option = el( 'option', '', nameOf( index ) + ( 'asc' === dir ? ' ↑' : ' ↓' ) );
				option.value = key + ':' + dir;
				picker.appendChild( option );
			} );
		} );
		picker.addEventListener( 'change', function () {
			var parts = picker.value.split( ':' );
			var index = keys.indexOf( parts[ 0 ] );
			if ( index >= 0 ) {
				sortBy( index, 'desc' === parts[ 1 ], true );
			}
		} );
		toolbar.insertBefore( picker, label.nextSibling );
		var saved = store ? store.getItem( 'formexposedMainwpSort' ) : null;
		if ( saved && /^[a-z]+:(asc|desc)$/.test( saved ) && keys.indexOf( saved.split( ':' )[ 0 ] ) >= 0 ) {
			sortBy( keys.indexOf( saved.split( ':' )[ 0 ] ), 'desc' === saved.split( ':' )[ 1 ], false );
		}

		// CSV of the rows shown, built in the browser.
		var csv = el( 'button', 'button fxm-csv' );
		csv.type = 'button';
		csv.appendChild( icon( 'dashicons-download' ) );
		csv.appendChild( document.createTextNode( ' ' + ( text.csv || 'CSV' ) ) );
		toolbar.appendChild( csv );
		csv.addEventListener( 'click', function () {
			var withMainwp = '1' === wrap.getAttribute( 'data-fxm-mainwp' );
			function cell( value ) {
				var v = String( null === value || undefined === value ? '' : value );
				if ( /^[=+\-@\t\r]/.test( v ) ) {
					v = "'" + v; // no formulas in spreadsheets
				}
				return '"' + v.replace( /"/g, '""' ) + '"';
			}
			function line( values ) {
				if ( ! withMainwp ) {
					values.splice( 3, 1 ); // the column "In MainWP" only with MainWP
				}
				return values.map( cell ).join( ',' );
			}
			var lines = [ line( ( text.csvHead || [] ).slice() ) ];
			Array.prototype.forEach.call( tbody.querySelectorAll( 'tr[data-fxm-level]' ), function ( row ) {
				if ( row.hidden ) {
					return;
				}
				var link = row.querySelector( '.fxm-report a' );
				lines.push( line( [
					row.getAttribute( 'data-fxm-name' ),
					row.getAttribute( 'data-fxm-host' ),
					row.getAttribute( 'data-fxm-space' ),
					'1' === row.getAttribute( 'data-fxm-in-mainwp' ) ? text.yes : text.no,
					row.getAttribute( 'data-fxm-label' ),
					row.getAttribute( 'data-fxm-score' ),
					row.getAttribute( 'data-fxm-day' ), // the day shown on the page (time zone of the site)
					row.getAttribute( 'data-fxm-monitoring' ),
					row.getAttribute( 'data-fxm-problems' ),
					row.getAttribute( 'data-fxm-bots' ),
					link ? link.href : '',
				] ) );
			} );
			var blob = new Blob( [ '\ufeff' + lines.join( '\r\n' ) ], { type: 'text/csv;charset=utf-8' } );
			var a = el( 'a' );
			a.href = URL.createObjectURL( blob );
			var now = new Date();
			var today = [ now.getFullYear(), ( '0' + ( now.getMonth() + 1 ) ).slice( -2 ), ( '0' + now.getDate() ).slice( -2 ) ].join( '-' );
			a.download = 'formexposed-portfolio-' + today + '.csv';
			document.body.appendChild( a );
			a.click();
			window.setTimeout( function () {
				URL.revokeObjectURL( a.href );
				a.remove();
			}, 1000 );
		} );

		// Copy a host name.
		if ( navigator.clipboard && window.isSecureContext ) {
			Array.prototype.forEach.call( tbody.querySelectorAll( '.fxm-site .fxm-host' ), function ( host ) {
				var copy = el( 'button', 'fxm-copy' );
				copy.type = 'button';
				copy.title = text.copy || '';
				copy.setAttribute( 'aria-label', ( text.copy || '' ) + ': ' + host.textContent );
				var ic = icon( 'dashicons-admin-page' );
				copy.appendChild( ic );
				host.parentNode.insertBefore( copy, host.nextSibling );
				copy.addEventListener( 'click', function () {
					navigator.clipboard.writeText( host.getAttribute( 'data-fxm-plain' ) || host.textContent ).then( function () {
						copy.classList.add( 'is-done' );
						ic.className = 'dashicons dashicons-yes';
						live.textContent = text.copied || '';
						window.setTimeout( function () {
							copy.classList.remove( 'is-done' );
							ic.className = 'dashicons dashicons-admin-page';
							live.textContent = '';
						}, 1600 );
					} );
				} );
			} );
		}
	}

	// A dot on the risk line: the row lights up (the link itself works without this).
	wrap.addEventListener( 'click', function ( event ) {
		var dot = event.target && event.target.closest ? event.target.closest( 'a.fxm-land-dot' ) : null;
		var row = dot ? document.getElementById( dot.getAttribute( 'href' ).slice( 1 ) ) : null;
		if ( ! row ) {
			return;
		}
		event.preventDefault();
		if ( row.hidden ) {
			var field = wrap.querySelector( '.fxm-search input' );
			if ( field ) {
				field.value = '';
			}
			term = '';
			filter( 'all', true );
			remember( 'all' );
		}
		row.scrollIntoView( { behavior: still ? 'auto' : 'smooth', block: 'center' } );
		row.classList.remove( 'fxm-flash' );
		void row.offsetWidth; // restart the animation
		row.classList.add( 'fxm-flash' );
		var first = row.querySelector( 'a, button' );
		if ( first ) {
			first.focus( { preventScroll: true } );
		}
	} );

	/* Removing the key: own dialog instead of a browser prompt. Esc, a click outside and "Cancel" close it. */
	if ( ! remove || ! form || 'function' !== typeof HTMLDialogElement ) {
		return;
	}
	remove.addEventListener( 'click', function ( event ) {
		if ( confirmed ) {
			return;
		}
		event.preventDefault();
		var dialog = el( 'dialog', 'fxm-dialog' );
		var heading = el( 'h2', '', text.title );
		var body = el( 'p', '', text.text );
		heading.id = 'fxm-dialog-title';
		body.id = 'fxm-dialog-text';
		dialog.setAttribute( 'aria-modal', 'true' );
		dialog.setAttribute( 'aria-labelledby', heading.id );
		dialog.setAttribute( 'aria-describedby', body.id );
		var actions = el( 'p', 'fxm-dialog-actions' );
		var cancel = el( 'button', 'button', text.cancel );
		var ok = el( 'button', 'button button-primary is-destructive', text.remove );
		cancel.type = 'button';
		ok.type = 'button';
		actions.appendChild( cancel );
		actions.appendChild( ok );
		dialog.appendChild( heading );
		dialog.appendChild( body );
		dialog.appendChild( actions );
		cancel.addEventListener( 'click', function () {
			dialog.close( 'cancel' );
		} );
		ok.addEventListener( 'click', function () {
			dialog.close( 'ok' );
		} );
		// A click on the dark backdrop (outside the box) is the same as "Cancel".
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target !== dialog ) {
				return;
			}
			var box = dialog.getBoundingClientRect();
			if ( e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom ) {
				dialog.close( 'cancel' );
			}
		} );
		// Tab stays inside the dialog: from the last button back to the first and the other way.
		dialog.addEventListener( 'keydown', function ( e ) {
			if ( 'Tab' !== e.key ) {
				return;
			}
			if ( e.shiftKey && document.activeElement === cancel ) {
				e.preventDefault();
				ok.focus();
			} else if ( ! e.shiftKey && document.activeElement === ok ) {
				e.preventDefault();
				cancel.focus();
			}
		} );
		dialog.addEventListener( 'close', function () {
			var yes = 'ok' === dialog.returnValue;
			dialog.remove();
			if ( yes ) {
				confirmed = true;
				remove.click();
			} else {
				remove.focus();
			}
		} );
		document.body.appendChild( dialog );
		dialog.showModal();
		cancel.focus();
	} );
}() );
