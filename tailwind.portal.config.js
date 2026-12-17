/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './resources/views/portal/**/*.blade.php',
        './resources/views/components/portal/**/*.blade.php',
        './resources/views/public/**/*.blade.php',
        './resources/views/layouts/public.blade.php',
    ],
    theme: {
        extend: {},
    },
    plugins: [],
};
