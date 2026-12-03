import './bootstrap';
import Alpine from 'alpinejs';

// Previously loaded from unpkg as `alpinejs@3.x.x` (unpinned). Bundling pins the version.
// Inline `alpine:init` listeners in the layouts still run: they are registered before
// this deferred module executes Alpine.start().
window.Alpine = Alpine;
Alpine.start();
