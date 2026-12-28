/* List of positions on the edit screen of a board member. */
( function () {
	const daftar = document.getElementById( 'mude-daftar-jabatan' );
	if ( ! daftar ) {
		return;
	}
	const templat = document.getElementById( 'mude-templat-jabatan' );
	const tambah = document.getElementById( 'mude-tambah-jabatan' );
	const status = document.getElementById( 'mude-status-jabatan' );
	const saran = JSON.parse( daftar.dataset.saran );
	const bahasa = [ 'id', 'de', 'en' ];
	const semuaBaris = () => [ ...daftar.querySelectorAll( '.mude-jabatan' ) ];
	const kolom = ( baris, kode ) => baris.querySelector( `[name$="[jabatan][${ kode }]"]` );
	const cari = ( nama ) => saran.find( ( s ) => s.id.toLowerCase() === nama.trim().toLowerCase() );
	let nomorBerikut = semuaBaris().length;

	function siapkan( baris ) {
		const indonesia = kolom( baris, 'id' );
		indonesia.setAttribute( 'list', 'mude-saran-jabatan' );
		baris.dataset.lama = indonesia.value;
	}

	function nomori() {
		semuaBaris().forEach( ( baris, i ) => {
			baris.querySelectorAll( '.mude-nomor' ).forEach( ( el ) => {
				el.textContent = i + 1;
			} );
		} );
	}

	function isi( baris, teks ) {
		bahasa.forEach( ( kode ) => {
			kolom( baris, kode ).value = teks ? teks[ kode ] : '';
		} );
		baris.dataset.lama = kolom( baris, 'id' ).value;
	}

	// Fills the role when the group has only one common role. Never touches a role somebody wrote.
	function kelompokBerubah( baris, kelompok ) {
		const nilai = bahasa.map( ( kode ) => kolom( baris, kode ).value.trim() );
		const kosong = nilai.every( ( n ) => n === '' );
		const lama = saran.find( ( s ) => bahasa.every( ( kode, i ) => s[ kode ] === nilai[ i ] ) );
		if ( ! kosong && ( ! lama || lama.kelompok === kelompok ) ) {
			return;
		}
		const pilihan = saran.filter( ( s ) => s.kelompok === kelompok );
		isi( baris, pilihan.length === 1 ? pilihan[ 0 ] : null );
		if ( pilihan.length === 1 ) {
			status.textContent = 'Nama jabatan diisi dalam tiga bahasa. Anda bisa mengubahnya.';
		} else if ( ! kosong ) {
			status.textContent = 'Kelompok berubah. Isi nama jabatan yang baru.';
		}
	}

	// A translation that belongs to the previous suggestion would be wrong for the new role.
	function jabatanBerubah( baris ) {
		const indonesia = kolom( baris, 'id' );
		const lama = cari( baris.dataset.lama );
		const baru = cari( indonesia.value );
		const pilihKelompok = baris.querySelector( 'select' );
		baris.dataset.lama = indonesia.value;

		let berubah = false;
		[ 'de', 'en' ].forEach( ( kode ) => {
			const input = kolom( baris, kode );
			const otomatis = input.value.trim() === '' || ( lama && input.value.trim() === lama[ kode ] );
			const nilai = baru ? baru[ kode ] : '';
			if ( otomatis && input.value !== nilai ) {
				input.value = nilai;
				berubah = true;
			}
		} );
		if ( baru && pilihKelompok.value === '' ) {
			pilihKelompok.value = baru.kelompok;
		}
		if ( berubah ) {
			status.textContent = baru
				? 'Bahasa Jerman dan Inggris diisi dari saran. Anda bisa mengubahnya.'
				: 'Jabatan ini tidak ada di saran. Isi juga bahasa Jerman dan Inggris.';
		}
	}

	tambah.addEventListener( 'click', () => {
		const wadah = document.createElement( 'div' );
		wadah.innerHTML = templat.innerHTML.replaceAll( '__NOMOR__', nomorBerikut++ );
		const baris = wadah.querySelector( '.mude-jabatan' );
		daftar.append( baris );
		siapkan( baris );
		nomori();
		status.textContent = 'Jabatan baru ditambahkan.';
		baris.querySelector( 'select' ).focus();
	} );

	daftar.addEventListener( 'click', ( e ) => {
		const tombol = e.target.closest( '.mude-hapus-jabatan' );
		if ( ! tombol ) {
			return;
		}
		const baris = tombol.closest( '.mude-jabatan' );
		const tetangga = baris.nextElementSibling || baris.previousElementSibling;
		baris.remove();
		nomori();
		status.textContent = 'Jabatan dihapus dari formulir. Simpan untuk menerapkannya.';
		( tetangga ? tetangga.querySelector( 'select' ) : tambah ).focus();
	} );

	daftar.addEventListener( 'change', ( e ) => {
		const baris = e.target.closest( '.mude-jabatan' );
		if ( e.target.matches( 'select' ) ) {
			kelompokBerubah( baris, e.target.value );
		} else if ( e.target === kolom( baris, 'id' ) ) {
			jabatanBerubah( baris );
		}
	} );

	semuaBaris().forEach( siapkan );
}() );
