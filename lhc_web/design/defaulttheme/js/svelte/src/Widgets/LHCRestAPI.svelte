<svelte:options customElement={{tag: 'lhc-rest-api', shadow: 'none'}}/>

<script>
    /** Requests of a bot Rest API, saved as JSON in the field `input_selector`. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON, setField } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import { onTab, removeRow, temporaryId } from '../lib/restapi.js';
    import Request from './RestAPI/Request.svelte';

    let {
        input_selector = '[name="configuration"]',
        // Number of cached responses, not set for a new Rest API
        cached = null,
        // Id of the Rest API, not set if operator can not see use cases
        use_cases = null,
        // Is there an extension to check spelling
        spelling = 'true'
    } = $props();

    const { t, initTranslations } = createI18n('bo_rest_api');

    let ready = $state(false);
    let config = $state({ host: '', log_code: '', sr_body: false, log_audit: false, log_system: false, ecache: false, parameters: [] });
    let activeId = $state(null);

    // Requests without a position are the last ones
    const order = (request) => request.position ?? Number.MAX_VALUE;
    let requests = $derived(config.parameters.toSorted((a, b) => order(a) - order(b)));

    // First request is shown after the opened one was deleted
    let active = $derived(requests.find((request) => request.id == activeId) ?? requests[0]);

    onMount(() => {
        const saved = parseJSON(document.querySelector(input_selector)?.value, {});
        saved.parameters = (Array.isArray(saved.parameters) ? saved.parameters : []).sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        saved.parameters.forEach((request) => (request.conditions ??= []));
        config = { ...config, ...saved };
        activeId = config.parameters[0]?.id;
        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(config));
        }
    });

    function addRequest() {
        activeId = temporaryId(config.parameters);
        config.parameters.push({
            method: 'GET',
            position: 0,
            authorization: '',
            api_key_location: 'header',
            query: [],
            header: [],
            conditions: [],
            postparams: [],
            userparams: [],
            output: [],
            id: activeId
        });
    }

    function cloneRequest(request) {
        const clone = $state.snapshot(request);
        // Secrets are never sent to the browser, they are copied from the original while saving
        if (!clone.cloned_from_id && (request.has_auth_password || request.has_auth_bearer || request.has_auth_api_key_key)) {
            clone.cloned_from_id = request.id;
        }
        activeId = clone.id = temporaryId(config.parameters);
        config.parameters.push(clone);
    }

    const reveal = (url) => lhc.revealModal({ url: WWW_DIR_JAVASCRIPT + url });
</script>

{#snippet check(key, label)}
    <div class="form-group">
        <label><input type="checkbox" {@attach model(config, key)}> {$t(label)}</label>
    </div>
{/snippet}

{#if ready}
<div class="form-group">
    <label>{$t('host')}</label>
    <input type="text" class="form-control" {@attach model(config, 'host')}>
</div>

{@render check('log_audit', 'log_audit')}
{@render check('log_system', 'log_system')}

<div class="row" class:d-none={!config.log_audit && !config.log_system}>
    <div class="col-6">
        <div class="form-group">
            <label>{$t('ignore_http_statuses')}</label>
            <input type="text" class="form-control form-control-sm" {@attach model(config, 'log_code')} placeholder="200">
        </div>
    </div>
    <div class="col-6 pt-4">
        {@render check('sr_body', 'skip_request_body')}
    </div>
</div>

<div class="form-group">
    <label><input type="checkbox" {@attach model(config, 'ecache')}> {$t('enable_cache')}</label>
    {#if cached !== null}
        <br>
        <button name="ClearCacheAction" value="clear_cache" class="btn btn-xs btn-warning">{$t('clear_cache')} ({cached})</button>
    {/if}
    <p><small><i>{$t('enable_cache_help')}</i></small></p>
</div>

<div class="btn-group btn-group-sm">
    <button class="btn btn-secondary" onclick={addRequest} type="button"><span class="material-icons">add</span>{$t('add_request')}</button>
    {#if use_cases !== null}
        <button type="button" class="btn btn-secondary" title={$t('use_cases_help')} onclick={() => use_cases && reveal('genericbot/usecases/restapi/' + use_cases)}><span class="material-icons">action_key</span>{$t('use_cases')}</button>
    {/if}
</div>

<span><a href="#" onclick={(event) => { event.preventDefault(); reveal('genericbot/help/cannedreplacerules?rest_api=1'); }}>{$t('explore')}</a> {$t('possible_chat_attributes')}</span>

{#if requests.length > 0}
    <ul class="nav nav-tabs nav-tabs-bold mt-3" role="tablist" {@attach onTab((link) => (activeId = link.dataset.request))}>
        {#each requests as request, index (request)}
            <li role="presentation" class="nav-item">
                <a class="nav-link" class:active={request === active} href="#param-tab-{request.id}" data-request={request.id} aria-controls="param-tab-{request.id}" role="tab" data-bs-toggle="tab">{request.name || $t('request') + ' ' + (index + 1)}</a>
            </li>
        {/each}
    </ul>

    <div class="tab-content">
        {#each requests as request, index (request)}
            <div role="tabpanel" class="tab-pane" class:active={request === active} id="param-tab-{request.id}">
                <Request {t} {request} {index} spelling={spelling === 'true'} clone={() => cloneRequest(request)} remove={() => removeRow(config.parameters, request)} />
            </div>
        {/each}
    </div>
{/if}
{/if}
