<svelte:options customElement={{tag: 'lhc-start-chat-conditions', shadow: 'none'}}/>

<script>
    /** Conditions deciding if the widget is shown, saved as JSON in the field `input_selector`. */
    import { onMount } from 'svelte';
    import { componentReady, moveItem, parseJSON, setField } from '../../lib/component.js';
    import { model } from '../../lib/model.svelte.js';
    import { initTranslations, t } from '../../lib/startchatform.js';
    import LogicSummary from '../Parts/LogicSummary.svelte';

    let { input_selector = 'textarea[name="pre_conditions"]' } = $props();

    const comparators = [
        ['gt', '>'],
        ['lt', '<'],
        ['gte', '>='],
        ['lte', '<='],
        ['eq', '='],
        ['neq', '!=']
    ];

    const textComparators = [
        ['in', /* t */ 'one_of'],
        ['like', /* t */ 'like'],
        ['notlike', /* t */ 'not_like'],
        ['contains', /* t */ 'contains']
    ];

    let ready = $state(false);
    let conditions = $state({
        online: [],
        maintenance: [],
        offline: [],
        disable: [],
        offline_enabled: false,
        disable_enabled: false,
        disable_message: ''
    });

    onMount(() => {
        const saved = parseJSON(document.querySelector(input_selector)?.value, null);
        if (saved) {
            conditions = saved;
        }
        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(conditions));
        }
    });

    function addCondition(list) {
        conditions[list] ??= [];
        conditions[list].push({ field: '', logic: 'and', comparator: 'eq' });
    }

    function deleteCondition(list, condition) {
        if (confirm('Are you sure?')) {
            conditions[list].splice(conditions[list].indexOf(condition), 1);
        }
    }

    function help(event) {
        event.preventDefault();
        lhc.revealModal({ url: WWW_DIR_JAVASCRIPT + 'genericbot/help/preconditions' });
    }
</script>

{#snippet helpLink()}<a href="#" onclick={help} class="material-icons text-muted">help</a>{/snippet}

{#snippet check(key, label)}
    <label class="d-block"><input type="checkbox" {@attach model(conditions, key)}> {$t(label)}</label>
{/snippet}

{#snippet rules(list, success, color)}
    {@const items = conditions[list] ?? []}
    <button type="button" class="btn btn-outline-secondary btn-xs" onclick={() => addCondition(list)}>{$t('add_condition')}</button><span class="text-muted ps-2"><small>{$t('conditions_optional')}</small></span>

    {#each items as condition, index (condition)}
        <div class="row pt-2">
            <div class="col-9">
                <div class="row">
                    <div class="col-4">
                        <input class="form-control form-control-sm" {@attach model(condition, 'field')} type="text" placeholder="field">
                    </div>
                    <div class="col-2">
                        <select class="form-control form-control-sm" {@attach model(condition, 'comparator')}>
                            {#each comparators as [value, sign] (value)}
                                <option {value}>{sign}</option>
                            {/each}
                            {#each textComparators as [value, label] (value)}
                                <option {value}>{$t(label)}</option>
                            {/each}
                        </select>
                    </div>
                    <div class="col-4">
                        <input class="form-control form-control-sm" {@attach model(condition, 'value')} type="text" placeholder="value">
                    </div>
                    <div class="col-2">
                        <select class="form-control form-control-sm" {@attach model(condition, 'logic')}>
                            <option value="and">AND</option>
                            <option value="or">OR</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="col-3">
                <div class="btn-group" role="group">
                    {#if index + 1 < items.length}
                        <button type="button" onclick={() => moveItem(items, condition, 1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_down</i></button>
                    {/if}
                    {#if index > 0}
                        <button type="button" onclick={() => moveItem(items, condition, -1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_up</i></button>
                    {/if}
                    <button type="button" onclick={() => deleteCondition(list, condition)} class="btn btn-sm btn-danger"><i class="material-icons me-0">delete</i></button>
                </div>
            </div>
        </div>
    {/each}

    <div class="pt-2">
        <LogicSummary {items} {success} {color} />
    </div>
{/snippet}

{#if ready}
<p class="pt-2">{$t('possible_use_cases')}</p>
<ul>
    <li>{$t('use_case_specific_visitors')}</li>
    <li>{$t('use_case_maintenance')}</li>
    <li>{$t('use_case_specific_players')}</li>
</ul>
<hr>

<p class="mb-1">
    <small class="text-muted">{$t('evaluation_order_help')}</small><br>
    <small class="text-muted">{$t('logic_help')}</small>
</p>

<p class="mb-1">
    <strong>{@render helpLink()}{$t('online_conditions')}:</strong><br>
    <small>{$t('online_conditions_help')}</small>
</p>
{@render rules('online', $t('success'))}

<hr>

<p class="mb-1">
    <strong>{@render helpLink()}{$t('offline_conditions')}:</strong><br>
    <small>{$t('offline_conditions_help')}</small><br>
    <small class="text-muted">{$t('offline_conditions_example')}</small><br>
    <small class="text-muted">{$t('offline_conditions_note')}</small>
</p>
{@render check('offline_enabled', 'enable_offline_mode')}
<div class:d-none={!conditions.offline_enabled}>
    {@render rules('offline', $t('success'))}
</div>

<hr>

<p class="mb-1">
    <strong>{@render helpLink()}{$t('disable_conditions')}</strong><br>
    <small>{$t('disable_conditions_help')}</small>
</p>
{@render check('disable_enabled', 'enable_disable_mode')}
<div class:d-none={!conditions.disable_enabled}>
    {@render rules('disable', $t('success'))}

    <label>{$t('disable_message')}</label>
    <textarea class="form-control form-control-sm" {@attach model(conditions, 'disable_message')}></textarea>
</div>

<hr>

<p class="mb-1"><strong>{$t('maintenance')}</strong></p>
{@render check('maintenance_mode', 'activate_maintenance_mode')}
<div class:d-none={!conditions.maintenance_mode}>
    {@render rules('maintenance', $t('maintenance_mode_activated'), 'bg-warning')}

    {@render check('maintenance_mode_widget', 'show_widget_in_maintenance_mode')}

    <label>{$t('disable_message')}</label>
    <textarea placeholder={$t('disable_message')} class="form-control form-control-sm" {@attach model(conditions, 'maintenance_mode_message')}></textarea>
    <ul>
        <li>{$t('maintenance_no_new_chats')}</li>
        <li>{$t('maintenance_active_chats')}</li>
        <li>{$t('maintenance_validation_error')}</li>
        <li>{$t('maintenance_turn_off')}</li>
    </ul>
</div>

<hr>

<p>{$t('widget_hidden_help')}</p>
{/if}
