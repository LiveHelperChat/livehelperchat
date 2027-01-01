<svelte:options customElement={{tag: 'lhc-theme-resources', shadow: 'none'}}/>

<script>
    /** Files of an admin theme, submitted as <scope>_name[<hash>], <scope>_hash[<hash>] and <scope>_file_<hash>. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';

    let {
        // static_content, static_js_content or static_css_content
        scope = '',
        theme_id = '',
        resources = '{}',
        // Addresses of the files, new ones are in the first directory
        site_url = '',
        images_url = ''
    } = $props();

    const { t, initTranslations } = createI18n('bo_theme_resources');

    let ready = $state(false);
    let list = $state([]);
    let draft = $state({ name: '' });

    // Resources without a file are the first ones
    let sorted = $derived([...list.filter((resource) => !resource.file), ...list.filter((resource) => resource.file)]);

    const address = (resource) => (resource.file_dir != '' ? site_url : images_url) + '/' + (resource.file_dir ?? '') + resource.file;

    const get = (url) => fetch(WWW_DIR_JAVASCRIPT + url, { headers: { Accept: 'application/json', 'X-CSRFToken': confLH.csrf_token } });

    onMount(() => {
        list = Object.values(parseJSON(resources, {}));
        componentReady($host(), initTranslations, () => (ready = true));
    });

    async function addResource() {
        const { hash } = await (await get('theme/gethash')).json();
        list.push({ name: draft.name, hash });
        draft.name = '';
    }

    function deleteResource(resource) {
        get('theme/deleteresource/' + theme_id + '/' + scope + '/' + resource.hash);
        list.splice(list.indexOf(resource), 1);
    }
</script>

{#if ready}
<div class="row">
    <div class="col-6">
        <div class="form-group">
            <label>{$t('resource_name_for_replacement')}</label>
            <div class="row">
                <div class="col-6">
                    <input type="text" class="form-control" {@attach model(draft, 'name')} placeholder={$t('please_enter_resource_identifier')}>
                </div>
                <div class="col-6">
                    <button type="button" class="btn btn-secondary col-12" onclick={addResource}>{$t('add_resource')}</button>
                </div>
            </div>
        </div>
    </div>
</div>

{#each sorted as resource (resource.hash)}
    <div class="form-group">
        <label class="col-form-label">{$t('resource_name_for_replacement')}</label>
        <div class="row">
            <div class="col-6">
                <input type="text" class="form-control form-control-sm" name="{scope}_name[{resource.hash}]" {@attach model(resource, 'name')}>
            </div>
            <div class="col-6">
                <input type="file" class="form-control form-control-sm" name="{scope}_file_{resource.hash}">
            </div>
        </div>
    </div>

    {#if resource.file}
        <div>
            <a target="_blank" href={address(resource)}>{resource.file}</a>
        </div>
    {/if}

    <button type="button" class="btn btn-danger btn-sm" onclick={() => deleteResource(resource)}>{$t('remove')}</button>
    <input type="hidden" name="{scope}_hash[{resource.hash}]" value={resource.hash}>
    <hr class="mb-1" style="margin-top: 5px">
{/each}
{/if}
