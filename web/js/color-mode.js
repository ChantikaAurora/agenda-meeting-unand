/*!
 * Color mode toggler for Bootstrap 5.3+
 * Based on https://getbootstrap.com/docs/5.3/customize/color-modes/
 *
 * Catatan penting:
 * Tema bawaan aplikasi ini adalah TERANG. Seluruh tampilan (tabel, kartu,
 * header) dirancang untuk latar terang, sehingga tema gelap TIDAK boleh
 * diaktifkan otomatis hanya karena sistem operasi pengguna memakai mode
 * gelap -- dulu perilaku itu membuat tabel tampak hitam dan teks header
 * sulit dibaca.
 *
 * Sekarang tema gelap hanya aktif bila pengguna benar-benar memilihnya
 * lewat tombol (dan pilihannya disimpan di localStorage).
 */
(() => {
    'use strict'

    const getStoredTheme = () => localStorage.getItem('theme')
    const setStoredTheme = theme => localStorage.setItem('theme', theme)

    // Default selalu terang. Preferensi sistem operasi sengaja diabaikan.
    const getPreferredTheme = () => getStoredTheme() || 'light'

    const setTheme = theme => {
        document.documentElement.setAttribute('data-bs-theme', theme)
    }

    const updateToggle = theme => {
        const toggle = document.getElementById('theme-toggle')
        if (!toggle) return
        toggle.textContent = theme === 'dark' ? '\u2600' : '\uD83C\uDF19'
        toggle.setAttribute(
            'aria-label',
            theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
        )
    }

    // Tema langsung dipaksa TERANG saat halaman dimuat, tanpa menunggu
    // preferensi tersimpan. Halaman admin/notulis/public tidak punya tombol
    // toggle dan memang dirancang terang, jadi tabelnya tidak akan pernah
    // berubah menjadi hitam.
    setTheme('light')

    document.addEventListener('DOMContentLoaded', () => {
        const toggle = document.getElementById('theme-toggle')

        // Tema gelap hanya berlaku di halaman yang benar-benar menyediakan
        // tombol toggle (mis. layout main). Di halaman lain tetap terang.
        const theme = toggle ? getPreferredTheme() : 'light'

        setTheme(theme)
        updateToggle(theme)

        if (toggle) {
            toggle.addEventListener('click', () => {
                const newTheme = document.documentElement.getAttribute('data-bs-theme') === 'dark'
                    ? 'light'
                    : 'dark'
                setStoredTheme(newTheme)
                setTheme(newTheme)
                updateToggle(newTheme)
            })
        }
    })
})()
