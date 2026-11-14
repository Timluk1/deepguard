// Глобальная точка входа: стили всего сайта.
import './styles/app.scss';

// Регистрируем картинки в сборке Vite, чтобы они попали в manifest.json
// и были доступны в Twig: {{ asset('assets/images/logo.svg', 'vite') }}
import.meta.glob(['./images/**']);
