<svelte:options customElement={{tag: 'lhc-canned-replace', shadow: 'none'}}/>

<script>
    /** Value, combinations and activity period of a replaceable variable. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, moveItem, parseJSON, setField } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import ActivityPeriod from './Parts/ActivityPeriod.svelte';
    import DepartmentDropdown from './Parts/DepartmentDropdown.svelte';
    import LogicSummary from './Parts/LogicSummary.svelte';

    let { variable = '{}', options = '{}', departments = '[]', input_selector = 'textarea[name="conditions"]' } = $props();

    const { t, initTranslations } = createI18n('bo_canned_replace');

    let ready = $state(false);
    let combinations = $state([]);
    let globals = $state({});
    let settings = $state({});
    let departmentList = $state([]);
    let departmentNames = $derived(Object.fromEntries(departmentList.map((department) => [department.id, department.name])));

    onMount(() => {
        settings = parseJSON(options, {});
        globals = parseJSON(variable, {});
        departmentList = parseJSON(departments, []);

        const dates = ['active_from', 'active_to'].concat(...Object.keys(settings.week_days).map((day) => [day + 'StartTime', day + 'EndTime']));

        combinations = parseJSON(document.querySelector(input_selector)?.value, []).map((combination) => {
            combination.cannedRepeatPeriod ??= '0';
            dates.forEach((key) => {
                // A date which was never set becomes an invalid one, it is saved as null.
                if (combination[key] !== null && combination[key] !== '') {
                    combination[key] = new Date(combination[key]);
                }
            });
            return combination;
        });

        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(combinations));
        }
    });

    function addCombination() {
        combinations.push({ conditions: [], value: '', cannedRepeatPeriod: '0', dep_id: '0', dep_ids: [], priority: 0 });
    }

    function addCondition(combination) {
        combination.conditions.push({ field: '', logic: 'and' });
    }

    function addDepartment(combination) {
        combination.dep_ids ??= [];
        if (!combination.dep_ids.includes(combination.dep_id)) {
            combination.dep_ids.push(combination.dep_id);
        }
    }

    function deleteElement(element, list) {
        if (confirm('Are you sure?')) {
            list.splice(list.indexOf(element), 1);
        }
    }
</script>

{#if ready}
<div class="pb-1">

    <ul class="nav nav-pills" role="tablist" id="canned-main-tabs" data-remember="true">
        <li role="presentation" class="nav-item"><a class="nav-link active" href="#default" aria-controls="default" role="tab" data-bs-toggle="tab">{$t('default')}</a></li>
        {#each combinations as combination, index (combination)}
            <li class="nav-item" role="presentation">
                <a href="#cmb-{index}" class="nav-link" aria-controls="cmb-{index}" role="tab" data-bs-toggle="tab">
                    <i class="material-icons">find_replace</i>{combination.name || 'Nr. ' + (index + 1)}
                    <span onclick={() => deleteElement(combination, combinations)} class="material-icons icon-close-chat">close</span>
                </a>
            </li>
        {/each}
        <li class="nav-item"><a href="#addcombination" class="nav-link" onclick={addCombination}><i class="material-icons">&#xE145;</i>{$t('add_combination')}</a></li>
        <li role="presentation" class="nav-item"><a class="nav-link" href="#activity-period" aria-controls="activity-period" role="tab" data-bs-toggle="tab">{$t('activity_period')}</a></li>
    </ul>
    <div class="tab-content">
        <div role="tabpanel" class="tab-pane active" id="default">
            <div class="form-group">
                <label>{$t('default_value')}</label>
                <textarea rows="15" class="form-control form-control-sm" name="default" value={globals.default}></textarea>
            </div>
        </div>
        {#each combinations as combination, index}
            <div role="tabpanel" class="tab-pane" id="cmb-{index}">

                <div class="form-group">
                    <label>{$t('tab_custom_name')}</label>
                    <input type="text" placeholder="Custom tab title" {@attach model(combination, 'name', { trim: false })} class="form-control form-control-sm" />
                </div>

                <div class="form-group">
                    <label>{$t('value')}</label>
                    <textarea rows="15" placeholder={$t('put_a_custom_value_here')} {@attach model(combination, 'value', { trim: false })} class="form-control form-control-sm"></textarea>
                </div>

                <div class="form-group">
                    <label>{$t('priority')}</label>
                    <input class="form-control form-control-sm" type="number" {@attach model(combination, 'priority')} />
                    <small><p>{$t('priority_help')}</p></small>
                </div>

                <div class="accordion pb-2" id="accordionExample-{index}">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="headingOne-{index}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne-{index}" aria-expanded="true" aria-controls="collapseOne-{index}">
                                {$t('conditions')}
                            </button>
                        </h2>
                        <div id="collapseOne-{index}" class="accordion-collapse collapse" aria-labelledby="headingOne-{index}" data-bs-parent="#accordionExample">
                            <div class="accordion-body">
                                <div class="row">
                                    <div class="col-12">
                                        <label>{$t('department_filter')}</label>
                                    </div>
                                    <div class="col-4">
                                        <div class="form-group">
                                            <DepartmentDropdown departments={departmentList} object={combination} key="dep_id" name="department_id-{index}" label={$t('choose_department')} change={() => addDepartment(combination)} />
                                        </div>
                                    </div>
                                    <div class="col-8">
                                        {#each combination.dep_ids as dep_id}
                                            <span role="tabpanel" onclick={() => deleteElement(dep_id, combination.dep_ids)} title="Click to remove" class="badge bg-secondary m-1 action-image">
                                                {departmentNames[dep_id]} <span class="material-icons text-warning me-0">delete</span>
                                            </span>
                                        {/each}
                                    </div>
                                </div>

                                <h6>{$t('advanced_filtering')} <a href="#" onclick={() => lhc.revealModal({'url': WWW_DIR_JAVASCRIPT + 'genericbot/help/cannedreplacerules'})} class="material-icons text-muted">help</a></h6>

                                <button type="button" class="btn btn-sm btn-secondary" onclick={() => addCondition(combination)}>{$t('add_condition')}</button>

                                {#each combination.conditions as condition, conditionIndex}
                                    <div class="row pt-1">
                                        <div class="col-9">
                                            <div class="row">
                                                <div class="col-4">
                                                    <input class="form-control form-control-sm" {@attach model(condition, 'field')} name="field[{conditionIndex}]" type="text" placeholder="field" />
                                                </div>
                                                <div class="col-2">
                                                    <select class="form-control form-control-sm" {@attach model(condition, 'comparator')}>
                                                        <option value="gt">&gt;</option>
                                                        <option value="lt">&lt;</option>
                                                        <option value="gte">&gt;=</option>
                                                        <option value="lte">&lt;=</option>
                                                        <option value="eq">=</option>
                                                        <option value="neq">!=</option>
                                                        <option value="like">like</option>
                                                        <option value="notlike">not like</option>
                                                        <option value="contains">contains</option>
                                                    </select>
                                                </div>
                                                <div class="col-4">
                                                    <input class="form-control form-control-sm" {@attach model(condition, 'value')} name="value[{conditionIndex}]" type="text" placeholder="value" />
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
                                            <div class="btn-group" role="group" aria-label="Basic example">
                                                {#if conditionIndex + 1 != combination.conditions.length}<button type="button" onclick={() => moveItem(combination.conditions, condition, 1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_down</i></button>{/if}
                                                {#if conditionIndex > 0}<button type="button" onclick={() => moveItem(combination.conditions, condition, -1)} class="btn btn-sm btn-secondary"><i class="material-icons">keyboard_arrow_up</i></button>{/if}
                                                <button type="button" onclick={() => deleteElement(condition, combination.conditions)} class="btn btn-sm btn-danger"><i class="material-icons me-0">delete</i></button>
                                            </div>
                                        </div>
                                    </div>
                                {/each}

                                <div class="pt-2">
                                    <LogicSummary items={combination.conditions} />
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="headingTwo-{index}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTwo-{index}" aria-expanded="false" aria-controls="collapseTwo-{index}">
                                {$t('activity_period')}
                            </button>
                        </h2>
                        <div id="collapseTwo-{index}" class="accordion-collapse collapse" aria-labelledby="headingTwo-{index}" data-bs-parent="#accordionExample-{index}">
                            <div class="accordion-body">
                                <ActivityPeriod target={combination} options={settings} t={$t} />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        {/each}

        <div role="tabpanel" class="tab-pane pb-2" id="activity-period">
            <ActivityPeriod target={globals} options={settings} t={$t} named />
        </div>
    </div>
</div>
{/if}
