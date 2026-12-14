/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,ts,jsx,tsx}'],
  theme: {
    extend: {
      colors: {
        store: {
          dark: '#181A20',
          cream: '#F5EFE6',
          soft: '#FAF9F6',
          orange: '#EA580C',
          orangeHover: '#C2410C',
          border: '#E5E7EB',
        },
        feedia: {
          bg: '#F7F9FB',
          border: '#EEF2F6',
          lime: '#A5E838',
          limeDark: '#84CC16',
        },
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
