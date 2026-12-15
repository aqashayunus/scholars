import './bootstrap';

import Alpine from 'alpinejs';
import { registerRowMenu } from './row-actions';

window.Alpine = Alpine;

registerRowMenu(Alpine);

Alpine.start();
