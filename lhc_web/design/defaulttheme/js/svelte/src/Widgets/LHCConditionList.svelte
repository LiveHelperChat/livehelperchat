<svelte:options customElement={{tag: 'lhc-condition-list', shadow: 'none'}}/>

<script>
    /** Conditions of a bot condition (`extended`) and of a chat priority rule. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON, setField } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import ConditionTester from './Parts/ConditionTester.svelte';

    let { input_selector = 'textarea[name="configuration"]', tools = '{}', extended = 'false' } = $props();

    const { t, initTranslations } = createI18n('bo_conditions');

    let ready = $state(false);
    let filters = $state([]);
    let isExtended = $derived(extended === 'true');

    const fieldOptions = {
        // Translated in the template
        'lhc.id': /* t */ 'chat_id_or_variable',
        'lhc.status': /* t */ 'chat_status',
        'lhc.dep_id': /* t */ 'department_id',
        'lhc.user_id': /* t */ 'user_id',
        'lhc.email': /* t */ 'email',
        'lhc.phone': /* t */ 'phone',
        'lhc.nick': /* t */ 'nickname',
        'lhc.country_code': /* t */ 'country_code',
        '{args.chat.chat_variables_array.msg_v}': /* t */ 'chat_variable',
        'msg_v': /* t */ 'chat_variable_accessible_directly',
        '{condition.identifier}': /* t */ 'reuse_existing_conditions',
        '{args.chat.id}': /* t */ 'chat_id_or_variable_args'
    };

    onMount(() => {
        filters = parseJSON(document.querySelector(input_selector)?.value, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(filters));
        }
    });

    function addFilter() {
        filters.push({ field: '', comparator: '=', value: '', field_math: false, value_math: false });
    }

    function removeFilter(filter) {
        filters.splice(filters.indexOf(filter), 1);
    }
</script>

{#if ready}
    <div class="btn-group btn-group-sm me-2 mb-2" role="group">
        <div class="input-group input-group-sm">
            <button type="button" onclick={addFilter} class="btn btn-sm btn-secondary text-nowrap">{$t('add_condition')}</button>
            <ConditionTester tools={parseJSON(tools, {})} />
        </div>
    </div>

    {#if filters.length > 0}
        <div class="row">
            <div class="col-11">
                <div class="row">
                    <div class="col-5"><label>{$t('field')}</label></div>
                    <div class="col-2"><label>{$t('condition')}</label></div>
                    <div class="col-5"><label>{$t('value')}</label></div>
                </div>
            </div>
        </div>
    {/if}

    {#each filters as filter, index (filter)}
        {@const isOr = isExtended && filter.comparator == 'start_or'}
        <div class="row form-group">
            <div class="col-12">
                <div class="row">
                    <div class="col-11">
                        <div class="row">
                            <div class="col-5" class:d-none={isOr}>
                                <input class="form-control form-control-sm" {@attach model(filter, 'field')} name="field[{index}]" type="text" placeholder="field" list={isExtended ? 'field-options-' + index : null}>
                                {#if isExtended}
                                    <datalist id="field-options-{index}">
                                        {#each Object.entries(fieldOptions) as [value, title]}
                                            <option {value}>{$t(title)}</option>
                                        {/each}
                                    </datalist>
                                    <label><input type="checkbox" {@attach model(filter, 'field_math')} name="field_math[{index}]"> {$t('parse_for_mathematical_outcome')}</label>
                                {/if}
                            </div>
                            <div class="col-2" class:offset-md-5={isOr}>
                                <select class="form-control form-control-sm" name="comparator[{index}]" {@attach model(filter, 'comparator')}>
                                    <option value="&gt;">&gt;</option>
                                    <option value="&lt;">&lt;</option>
                                    <option value="&gt;=">&gt;=</option>
                                    <option value="&lt;=">&lt;=</option>
                                    <option value="=">=</option>
                                    <option value="!=">!=</option>
                                    <option value="like">{$t('text_like')}</option>
                                    <option value="notlike">{$t('text_not_like')}</option>
                                    <option value="contains">{$t('contains')}</option>
                                    {#if isExtended}<option value="start_or">{$t('start_of_or')}</option>{/if}
                                    <option value="in_list">{$t('in_list')}</option>
                                    <option value="in_list_lowercase">{isExtended ? $t('in_list_lowercase') : $t('in_list_items_lowercase')}</option>
                                    {#if isExtended}
                                        <option value="not_in_list">{$t('not_in_list')}</option>
                                        <option value="not_in_list_lowercase">{$t('not_in_list_lowercase')}</option>
                                    {/if}
                                </select>
                            </div>
                            <div class="col-5" class:d-none={isOr}>
                                <input class="form-control form-control-sm" {@attach model(filter, 'value')} name="value[{index}]" type="text" placeholder="value">
                                {#if isExtended}
                                    <label><input type="checkbox" {@attach model(filter, 'value_math')} name="value_math[{index}]"> {$t('parse_for_mathematical_outcome')}</label>
                                {/if}
                            </div>
                        </div>
                    </div>
                    <div class="col-1">
                        <button type="button" class="btn btn-danger btn-sm btn-block" onclick={() => removeFilter(filter)}><i class="material-icons me-0">&#xE872;</i></button>
                    </div>
                </div>
            </div>
        </div>
    {/each}
{/if}
