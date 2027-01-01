<svelte:options customElement={{tag: 'lhc-webhook-conditions', shadow: 'none'}}/>

<script>
    /** Conditions of a webhook (`extended`) and of a mail matching rule. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, moveItem, parseJSON, setField } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import ConditionTester from './Parts/ConditionTester.svelte';
    import LogicSummary from './Parts/LogicSummary.svelte';

    let { input_selector = 'textarea[name="configuration"]', tools = '{}', extended = 'false' } = $props();

    const { t, initTranslations } = createI18n('bo_conditions');

    let ready = $state(false);
    let conditions = $state([]);
    let form = $state({ type: '1' });
    let isExtended = $derived(extended === 'true');

    onMount(() => {
        conditions = parseJSON(document.querySelector(input_selector)?.value, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(conditions));
        }
    });

    function makeId(length) {
        const possible = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        return Array.from({ length }, () => possible.charAt(Math.floor(Math.random() * possible.length))).join('');
    }

    function addCondition() {
        conditions.push({ _id: makeId(10), type: form.type, logic: 'and' });
    }

    function deleteCondition(condition) {
        if (confirm('Are you sure?')) {
            conditions.splice(conditions.indexOf(condition), 1);
        }
    }
</script>

{#if ready}
    <div class="row mb-2">
        <div class="col-6">
            <select class="form-control form-control-sm" {@attach model(form, 'type')}>
                <option value="1">{$t('visitor_message_contains')}</option>
                <option value="3">{$t('compare_attribute')}</option>
                <option value="4">{$t('start_of_or')}</option>
            </select>
        </div>
        <div class="col-6">
            <div class="btn-group btn-group-sm me-2 mb-2" role="group">
                <div class="input-group input-group-sm">
                    <button type="button" class="btn btn-sm" class:btn-secondary={isExtended} class:btn-light={!isExtended} onclick={addCondition}>Add</button>
                    <ConditionTester tools={parseJSON(tools, {})} />
                </div>
            </div>
        </div>
    </div>

    {#each conditions as condition, index}
        <div class="row">
            <div class="col-8 pb-2">
                {#if condition.type == 1}
                    <label>{$t('visitor_message_contains')}</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">{index + 1}</span>
                        <input type="text" {@attach model(condition, 'message_contains')} class="form-control form-control-sm">
                    </div>
                {:else if condition.type == 3}
                    <div class="row">
                        <div class="col-4">
                            <div class="form-group">
                                <label>{$t('attribute')}</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">{index + 1}</span>
                                    <input type="text" {@attach model(condition, 'attr')} placeholder="yes, thanks" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="form-group">
                                <label>{$t('condition')}</label>
                                <select class="form-control form-control-sm" {@attach model(condition, 'condition')}>
                                    <option value="gt">&gt;</option>
                                    <option value="gte">&gt;=</option>
                                    <option value="lt">&lt;</option>
                                    <option value="lte">&lt;=</option>
                                    <option value="eq">=</option>
                                    <option value="neq">!=</option>
                                    <option value="empty">{isExtended ? $t('empty') : 'is empty'}</option>
                                    <option value="notempty">{isExtended ? $t('not_empty') : 'not empty'}</option>
                                    <option value="like">{$t('text_like')}</option>
                                    <option value="notlike">{$t('text_not_like')}</option>
                                    {#if isExtended}
                                        <option value="contains">{$t('contains')}</option>
                                        <option value="in_list">{$t('in_list')}</option>
                                        <option value="in_list_lowercase">{$t('in_list_lowercase')}</option>
                                        <option value="not_in_list">{$t('not_in_list')}</option>
                                        <option value="not_in_list_lowercase">{$t('not_in_list_lowercase')}</option>
                                    {/if}
                                </select>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="form-group">
                                <label>{$t('value')}</label>
                                <input type="text" {@attach model(condition, 'value')} placeholder="yes, thanks" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>
                {:else if condition.type == 4}
                    <div class="text-center fw-bold mt-4">{$t('or')}</div>
                {/if}
            </div>
            <div class="col-2">
                <label class="d-block">&nbsp;</label>
                {#if condition.type != 4}
                    <select class="form-control form-control-sm" {@attach model(condition, 'logic')}>
                        <option value="and">{$t('and')}</option>
                        <option value="or">{$t('or')}</option>
                    </select>
                {/if}
            </div>
            <div class="col-2">
                <label class="d-block">&nbsp;</label>
                <div class="btn-group" role="group" aria-label="Basic example">
                    {#if index > 0}<button type="button" onclick={() => moveItem(conditions, condition, -1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_up</i></button>{/if}
                    {#if index + 1 != conditions.length}<button type="button" onclick={() => moveItem(conditions, condition, 1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_down</i></button>{/if}
                    <button type="button" onclick={() => deleteCondition(condition)} class="btn btn-sm btn-danger"><i class="material-icons me-0">delete</i></button>
                </div>
            </div>
        </div>
    {/each}

    <LogicSummary items={conditions} or={$t('or')} success={$t('success')} />
{/if}
