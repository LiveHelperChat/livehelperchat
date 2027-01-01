<script>
    /** Key, value and description rows of `request[name]`. */
    import { model } from '../../lib/model.svelte.js';
    import { addRow, removeRow } from '../../lib/restapi.js';

    let { t, request, name } = $props();
</script>

<button type="button" class="btn btn-secondary btn-xs" onclick={() => addRow(request, name)}>{$t('add_param')}</button>

{#each request[name] ?? [] as row (row)}
    <div class="row mt-2">
        <div class="col-4">
            <input type="text" class="form-control form-control-sm" {@attach model(row, 'key')} placeholder="Key">
        </div>
        <div class="col-4">
            <input type="text" class="form-control form-control-sm" {@attach model(row, 'value')} placeholder="Value">
        </div>
        <div class="col-3">
            <input type="text" class="form-control form-control-sm" {@attach model(row, 'description')} placeholder={$t('description')}>
        </div>
        <div class="col-1">
            <button type="button" class="btn btn-danger d-block w-100 btn-xs" onclick={() => removeRow(request[name], row)}>-</button>
        </div>
    </div>
{/each}
