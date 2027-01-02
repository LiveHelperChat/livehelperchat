<svelte:options customElement={{tag: 'lhc-start-chat-fields', shadow: 'none'}}/>

<script>
    /** Custom fields of the start chat form, submitted as customField*[]. */
    import { onMount } from 'svelte';
    import { componentReady, moveItem, parseJSON } from '../../lib/component.js';
    import { model } from '../../lib/model.svelte.js';
    import { initTranslations, t } from '../../lib/startchatform.js';

    let { fields = '[]' } = $props();

    const types = [
        ['text', /* t */ 'text'],
        ['password', /* t */ 'password'],
        ['hidden', /* t */ 'hidden'],
        ['dropdown', /* t */ 'dropdown']
    ];

    const visibilities = [
        ['all', /* t */ 'offline_and_online_form'],
        ['off', /* t */ 'only_offline'],
        ['on', /* t */ 'only_online']
    ];

    const conditions = [
        ['always', /* t */ 'always'],
        ['uempty', /* t */ 'username_is_empty']
    ];

    let ready = $state(false);
    let list = $state([]);
    let draft = $state({ size: 6, fieldtype: 'text', visibility: 'all', showcondition: 'always', priority: 50 });

    onMount(() => {
        list = parseJSON(fields, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });

    function help(event, topic) {
        event.preventDefault();
        lhc.revealModal({ url: WWW_DIR_JAVASCRIPT + 'genericbot/help/' + topic });
    }
</script>

{#snippet input(field, key, label, name, size = 'form-control-sm')}
    <div class="form-group">
        <label>{$t(label)}</label>
        <input type="text" class="form-control {size}" {name} {@attach model(field, key)}>
    </div>
{/snippet}

{#snippet select(field, key, options, label, name, size = 'form-control-sm')}
    <div class="form-group">
        <label>{$t(label)}</label>
        <select class="form-control {size}" {name} {@attach model(field, key)}>
            {#each options as [value, title] (value)}
                <option {value}>{$t(title)}</option>
            {/each}
        </select>
    </div>
{/snippet}

{#if ready}
<div class="row">
    <div class="col-3">{@render input(draft, 'fieldname', /* t */ 'field_label', null, '')}</div>
    <div class="col-3">{@render input(draft, 'defaultvalue', /* t */ 'default_value', null, '')}</div>
    <div class="col-3">{@render select(draft, 'fieldtype', types, /* t */ 'type', null, '')}</div>
    <div class="col-3">{@render select(draft, 'visibility', visibilities, /* t */ 'visible_on', null, '')}</div>
    <div class="col-3">{@render select(draft, 'showcondition', conditions, /* t */ 'show_if', null, '')}</div>
    <div class="col-3">{@render input(draft, 'size', /* t */ 'size', null, '')}</div>
    <div class="col-3">{@render input(draft, 'fieldidentifier', /* t */ 'field_identifier', null, '')}</div>
    <div class="col-3">
        <label><input type="checkbox" {@attach model(draft, 'isrequired')}> {$t('is_required')}</label><br>
        <label><input type="checkbox" {@attach model(draft, 'hide_prefilled')}> {$t('hide_if_prefilled')}</label>
    </div>
    <div class="col-3">
        <div class="form-group">
            <label>{$t('options')}</label>
            <textarea class="form-control" {@attach model(draft, 'options')} placeholder={$t('each_option_in_new_line')}></textarea>
        </div>
    </div>
    <div class="col-3">
        <button type="button" class="btn btn-secondary col-12" onclick={() => list.push($state.snapshot(draft))}>{$t('add_a_field')}</button>
    </div>
</div>

<hr>

<div class="row">
    {#each list as field, index (field)}
        <div class="col-6">
            <div class="form-group">
                <div class="btn-group float-end" role="group">
                    ID [{index}]&nbsp;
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
                        <label><a href="#" onclick={(event) => help(event, 'fieldlabel')} class="material-icons text-muted">help</a>{$t('field_label')}</label>
                        <input type="text" class="form-control form-control-sm" name="customFieldLabel[]" {@attach model(field, 'fieldname')}>
                    </div>
                </div>
                <div class="col-6">{@render select(field, 'fieldtype', types, 'type', 'customFieldType[]')}</div>
                <div class="col-6">{@render input(field, 'fieldidentifier', 'field_identifier', 'customFieldIdentifier[]')}</div>
                <div class="col-6">{@render input(field, 'size', 'size', 'customFieldSize[]')}</div>
                <div class="col-6">{@render select(field, 'visibility', visibilities, 'visible_on', 'customFieldVisibility[]')}</div>
                <div class="col-6">{@render input(field, 'priority', /* t */ 'priority', 'customFieldPriority[]')}</div>
                <div class="col-6">
                    <label><input type="checkbox" name="customFieldIsrequired[{index}]" value="true" {@attach model(field, 'isrequired')}> {$t('is_required')}</label>
                </div>
                <div class="col-6">
                    <label><input type="checkbox" name="customFieldHidePrefilled[{index}]" {@attach model(field, 'hide_prefilled')}> {$t('hide_if_prefilled')}</label>
                </div>
                <div class="col-6">{@render input(field, 'defaultvalue', 'default_value', 'customFieldDefaultValue[]')}</div>
                <div class="col-6">{@render select(field, 'showcondition', conditions, 'show_if', 'customFieldCondition[]')}</div>
            </div>

            <div class="form-group">
                <label><a href="#" onclick={(event) => help(event, 'dropdownoptions')} class="material-icons text-muted">help</a>{$t('options')}</label>
                <textarea name="customFieldOptions[]" class="form-control" {@attach model(field, 'options')} placeholder={$t('each_option_in_new_line')}></textarea>
            </div>
        </div>
    {/each}
</div>
{/if}
