<svelte:options customElement={{tag: 'lhc-invitation-events', shadow: 'none'}}/>

<script>
    /** Events of a proactive invitation, submitted as event_variable[], min_number[], during_seconds[] and event_id[]. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';

    let { events = '[]', variables = '[]' } = $props();

    const { t, initTranslations } = createI18n('bo_invitation');

    let ready = $state(false);
    let eventList = $state([]);
    let variableList = $state.raw([]);

    onMount(() => {
        eventList = parseJSON(events, []);
        variableList = parseJSON(variables, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });

    function addEvent() {
        eventList.push({ event_type: 0, min_number: 1, during_seconds: 0, id: 'temp' + new Date().getTime() });
    }
</script>

{#if ready}
<input type="button" class="btn btn-secondary" onclick={addEvent} value={$t('add_event')}>

<hr>

<div class="row">
    {#each eventList as event (event)}
        <div class="col-12">
            <div class="row">
                <div class="col-4">
                    <div class="form-group">
                        <label>{$t('event')}</label>
                        <select name="event_variable[]" class="form-control form-control-sm" {@attach model(event, 'event_type')}>
                            <option value="0">{$t('select_event')}</option>
                            {#each variableList as variable (variable.id)}
                                <option value={variable.id}>{variable.name}</option>
                            {/each}
                        </select>
                    </div>
                </div>
                <div class="col-3">
                    <div class="form-group">
                        <label>{$t('min_number_of_times')}</label>
                        <input type="text" class="form-control form-control-sm" name="min_number[]" {@attach model(event, 'min_number')}>
                    </div>
                </div>
                <div class="col-3">
                    <div class="form-group">
                        <label>{$t('during_last_n_seconds')}</label>
                        <input type="text" class="form-control form-control-sm" name="during_seconds[]" {@attach model(event, 'during_seconds')}>
                    </div>
                </div>
                <div class="col-2">
                    <label>&nbsp;</label><br>
                    <button type="button" class="btn btn-danger btn-sm" onclick={() => eventList.splice(eventList.indexOf(event), 1)}>{$t('remove')}</button>
                </div>
                <input type="hidden" name="event_id[]" value={event.id}>
            </div>
        </div>
    {/each}
</div>
{/if}
