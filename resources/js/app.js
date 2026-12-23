import './bootstrap';

import Alpine from 'alpinejs';
import { registerRowMenu } from './row-actions';
import { registerSheetDrag } from './mobile-app';
import { registerPhoneTables } from './phone-tables';
import { registerTableTools } from './table-tools';
import './notify'; // styled notices + confirm dialogs (replaces the browser alert box)

window.Alpine = Alpine;

registerRowMenu(Alpine);
registerSheetDrag();
registerPhoneTables();
registerTableTools();

Alpine.start();
