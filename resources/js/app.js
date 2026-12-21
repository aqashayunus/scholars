import './bootstrap';

import Alpine from 'alpinejs';
import { registerRowMenu } from './row-actions';
import { registerSheetDrag } from './mobile-app';
import './notify'; // styled notices + confirm dialogs (replaces the browser alert box)

window.Alpine = Alpine;

registerRowMenu(Alpine);
registerSheetDrag();

Alpine.start();
