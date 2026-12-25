import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Inter est servie par l'application (@fontsource/inter) : aucune requête externe.
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            // Couleurs des maquettes validées (canevas « Alpha ERP — maquettes des modules »).
            colors: {
                fond: '#F6F6F3',
                encre: {
                    DEFAULT: '#1A1A1A',
                    douce: '#3A3A3A',
                    discrete: '#5A5A5A',
                },
                bordure: {
                    DEFAULT: '#E3E3DD',
                    legere: '#F0F0EA',
                    champ: '#C9C9C0',
                },
                piste: '#ECECE6',
                accent: {
                    DEFAULT: '#0F5C8C',
                    sombre: '#0B4A72',
                    clair: '#E6F0F7',
                },
                alerte: {
                    fond: '#FFF1D6',
                    texte: '#7A4A00',
                },
                succes: {
                    fond: '#DFF3E7',
                    texte: '#14532D',
                },
                // Absent des maquettes : refus (stockage au-dessus de l'en-finitions) et erreurs.
                danger: {
                    fond: '#FDE4E1',
                    texte: '#8A1C12',
                },
            },
        },
    },

    plugins: [forms],
};
