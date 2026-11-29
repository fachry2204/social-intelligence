import animate from 'tailwindcss-animate'
export default { darkMode: ['class'], content: ['./resources/**/*.blade.php','./resources/**/*.vue','./resources/**/*.js'], theme: { extend: { fontFamily: { sans: ['Inter','Segoe UI','sans-serif'] } } }, plugins: [animate] }
