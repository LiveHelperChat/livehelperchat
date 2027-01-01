<script>
    /** A secret which is never sent back to the browser, `has_<name>` tells if there is a saved one. */
    import { model } from '../../lib/model.svelte.js';

    let { t, request, name, label, placeholder, clear } = $props();

    let configured = $derived(request['has_' + name]);
    let cleared = $derived(request['clear_' + name]);
</script>

<label>
    {label}
    {#if configured && !cleared}<span class="badge bg-success ms-1">{$t('configured')}</span>{/if}
</label>
<input type="password" autocomplete="new-password" class="form-control form-control-sm" {@attach model(request, name)} disabled={cleared} placeholder={configured ? '********' : placeholder}>
{#if configured}
    <div class="form-check mt-1">
        <label class="form-check-label small text-muted">
            <input class="form-check-input" type="checkbox" {@attach model(request, 'clear_' + name, { change: (checked) => checked && (request[name] = '') })}>
            {clear}
        </label>
    </div>
    {#if !cleared}<small class="text-muted">{$t('leave_blank_to_keep_current_value')}</small>{/if}
{/if}
