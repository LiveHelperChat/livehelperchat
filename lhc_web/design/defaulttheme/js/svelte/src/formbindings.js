import { bind } from './lib/bindings.js';

// Public forms, their content can have ng-model, ng-show, {{ expression }}, etc.
bind(document.body, 'ng-', true);
