<svelte:options customElement={{tag: 'lhc-start-chat-url-fields', shadow: 'none'}}/>

<script>
    /** Arguments of the page address saved with a chat, submitted as customFieldURLIdentifier[] and customFieldURLName[]. */
    import { onMount } from 'svelte';
    import { componentReady, moveItem, parseJSON } from '../../lib/component.js';
    import { model } from '../../lib/model.svelte.js';
    import { initTranslations, t } from '../../lib/startchatform.js';

    let { fields = '[]' } = $props();

    let ready = $state(false);
    let list = $state([]);
    let draft = $state({});

    onMount(() => {
        list = parseJSON(fields, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });
</script>

{#if ready}
<p>{$t('url_arguments_help')}</p>

<div class="row">
    <div class="col-3">
        <div class="form-group">
            <label>{$t('argument_identifier')}</label>
            <input type="text" {@attach model(draft, 'fieldidentifier')} placeholder="id" class="form-control form-control-sm">
        </div>
    </div>
    <div class="col-3">
        <div class="form-group">
            <label>{$t('argument_name')}</label>
            <input type="text" {@attach model(draft, 'fieldname')} placeholder="ID" class="form-control form-control-sm">
        </div>
    </div>
</div>

<div class="row">
    <div class="col-6">
        <button type="button" class="btn btn-secondary col-12" onclick={() => list.push($state.snapshot(draft))}>{$t('add_a_field')}</button>
    </div>
</div>

<hr>

<div class="row">
    {#each list as field, index (field)}
        <div class="col-6">
            <div class="form-group">
                <div class="btn-group float-end" role="group">
                    {#if index > 0}
                        <button type="button" class="btn btn-secondary btn-xs" onclick={() => moveItem(list, field, -1)}>&laquo; {$t('left')}</button>
                    {/if}
                    {#if index < list.length - 1}
                        <button type="button" class="btn btn-secondary btn-xs" onclick={() => moveItem(list, field, 1)}>{$t('right')} &raquo;</button>
                    {/if}
                </div>
                <button type="button" class="btn btn-danger btn-xs" onclick={() => list.splice(list.indexOf(field), 1)}>{$t('remove')}</button>
            </div>

            <div class="row">
                <div class="col-6">
                    <div class="form-group">
                        <label>{$t('argument_identifier')}</label>
                        <input type="text" class="form-control" name="customFieldURLIdentifier[]" {@attach model(field, 'fieldidentifier')}>
                    </div>
                </div>
                <div class="col-6">
                    <div class="form-group">
                        <label>{$t('argument_name')}</label>
                        <input type="text" class="form-control" name="customFieldURLName[]" {@attach model(field, 'fieldname')}>
                    </div>
                </div>
            </div>
        </div>
    {/each}
</div>
{/if}
