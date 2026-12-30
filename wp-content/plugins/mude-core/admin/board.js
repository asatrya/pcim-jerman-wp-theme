/* List of positions on the edit screen of a board member. */
( function () {
	const list = document.getElementById( 'mude-position-list' );
	if ( ! list ) {
		return;
	}
	const template = document.getElementById( 'mude-position-template' );
	const addButton = document.getElementById( 'mude-add-position' );
	const status = document.getElementById( 'mude-position-status' );
	const suggestions = JSON.parse( list.dataset.suggestions );
	const languages = [ 'id', 'de', 'en' ];
	const allRows = () => [ ...list.querySelectorAll( '.mude-position' ) ];
	const field = ( row, code ) => row.querySelector( `[name$="[role][${ code }]"]` );
	const findSuggestion = ( name ) => suggestions.find( ( s ) => s.id.toLowerCase() === name.trim().toLowerCase() );
	let nextNumber = allRows().length;

	function prepare( row ) {
		const indonesianField = field( row, 'id' );
		indonesianField.setAttribute( 'list', 'mude-role-suggestions' );
		row.dataset.previous = indonesianField.value;
	}

	function renumber() {
		allRows().forEach( ( row, i ) => {
			row.querySelectorAll( '.mude-number' ).forEach( ( el ) => {
				el.textContent = i + 1;
			} );
		} );
	}

	function fill( row, texts ) {
		languages.forEach( ( code ) => {
			field( row, code ).value = texts ? texts[ code ] : '';
		} );
		row.dataset.previous = field( row, 'id' ).value;
	}

	// Fills the role when the group has only one common role. Never touches a role somebody wrote.
	function groupChanged( row, group ) {
		const values = languages.map( ( code ) => field( row, code ).value.trim() );
		const blank = values.every( ( n ) => n === '' );
		const previous = suggestions.find( ( s ) => languages.every( ( code, i ) => s[ code ] === values[ i ] ) );
		if ( ! blank && ( ! previous || previous.group === group ) ) {
			return;
		}
		const choices = suggestions.filter( ( s ) => s.group === group );
		fill( row, choices.length === 1 ? choices[ 0 ] : null );
		if ( choices.length === 1 ) {
			status.textContent = 'Nama jabatan diisi dalam tiga bahasa. Anda bisa mengubahnya.';
		} else if ( ! blank ) {
			status.textContent = 'Kelompok berubah. Isi nama jabatan yang baru.';
		}
	}

	// A translation that belongs to the previous suggestion would be wrong for the new role.
	function roleChanged( row ) {
		const indonesianField = field( row, 'id' );
		const previous = findSuggestion( row.dataset.previous );
		const match = findSuggestion( indonesianField.value );
		const groupSelect = row.querySelector( 'select' );
		row.dataset.previous = indonesianField.value;

		let changed = false;
		[ 'de', 'en' ].forEach( ( code ) => {
			const input = field( row, code );
			const automatic = input.value.trim() === '' || ( previous && input.value.trim() === previous[ code ] );
			const values = match ? match[ code ] : '';
			if ( automatic && input.value !== values ) {
				input.value = values;
				changed = true;
			}
		} );
		if ( match && groupSelect.value === '' ) {
			groupSelect.value = match.group;
		}
		if ( changed ) {
			status.textContent = match
				? 'Bahasa Jerman dan Inggris diisi dari saran. Anda bisa mengubahnya.'
				: 'Jabatan ini tidak ada di saran. Isi juga bahasa Jerman dan Inggris.';
		}
	}

	addButton.addEventListener( 'click', () => {
		const container = document.createElement( 'div' );
		container.innerHTML = template.innerHTML.replaceAll( '__NUMBER__', nextNumber++ );
		const row = container.querySelector( '.mude-position' );
		list.append( row );
		prepare( row );
		renumber();
		status.textContent = 'Jabatan baru ditambahkan.';
		row.querySelector( 'select' ).focus();
	} );

	list.addEventListener( 'click', ( e ) => {
		const button = e.target.closest( '.mude-remove-position' );
		if ( ! button ) {
			return;
		}
		const row = button.closest( '.mude-position' );
		const neighbour = row.nextElementSibling || row.previousElementSibling;
		row.remove();
		renumber();
		status.textContent = 'Jabatan dihapus dari formulir. Simpan untuk menerapkannya.';
		( neighbour ? neighbour.querySelector( 'select' ) : addButton ).focus();
	} );

	list.addEventListener( 'change', ( e ) => {
		const row = e.target.closest( '.mude-position' );
		if ( e.target.matches( 'select' ) ) {
			groupChanged( row, e.target.value );
		} else if ( e.target === field( row, 'id' ) ) {
			roleChanged( row );
		}
	} );

	allRows().forEach( prepare );
}() );
