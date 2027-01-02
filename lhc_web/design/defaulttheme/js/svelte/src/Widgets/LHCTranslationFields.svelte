<svelte:options customElement={{tag: 'lhc-translation-fields', shadow: 'none'}}/>

<script>
    /** Languages and text of every translation of a field, their tabs are rendered by lhc-translation-tabs. */
    import { onMount } from 'svelte';
    import { componentReady, parseJSON } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import { dialects, initTranslations, t, toggleCode, toggleDialect, translationGroup } from '../lib/translations.svelte.js';
    import BBCodeToolbar from './Parts/BBCodeToolbar.svelte';

    let {
        identifier,
        translations = '[]',
        // Names of the submitted fields without the index
        languages_name,
        content_name,
        type = 'text',
        rows = '',
        label = '',
        placeholder = '',
        bbcode = 'false'
    } = $props();

    let group = $state.raw(null);

    onMount(() => {
        const shared = translationGroup(identifier);
        shared.load(parseJSON(translations, []));
        componentReady($host(), initTranslations, () => (group = shared));
    });

    function isListed(translation, dialect) {
        if (group.query === '') {
            return translation.complete[dialect.lang.id];
        }
        return group.query === '*' || dialect.lang.name.toLowerCase().includes(group.query.toLowerCase());
    }

    function removeTranslation(translation) {
        jQuery($host()).closest('.tab-content').prevAll('.nav-tabs').first().find('.nav-link').first().tab('show');
        group.remove(translation);
    }
</script>

{#snippet code(translation, index, dialect, value)}
    <label class="fs12 mb-0">
        <input name="{languages_name}[{index}][]" type="checkbox" {value} checked={translation.languages.includes(value)} onchange={() => toggleCode(translation, value)}> {dialect.lang_name} [{value}]
    </label>
    <br>
{/snippet}

{#if group}
    {#each group.translations as translation, index (translation)}
        <div role="tabpanel" class="tab-pane pt-2" id="lang-{identifier}-{index}">
            <div class="row mb-1">
                <div class="col-1"><a class="btn btn-sm btn-danger d-block" onclick={() => removeTranslation(translation)}><i class="material-icons me-0">&#xE15B;</i></a></div>
                <div class="col-11"><input type="text" {@attach model(group, 'query')} placeholder={$t('search_language')} class="form-control form-control-sm"></div>
            </div>

            <div class="form-group">
                <div class="row" style="max-height: 200px;overflow-y: scroll">
                    {#each dialects() as dialect (dialect.lang.id)}
                        <div class="col-3" class:d-none={!isListed(translation, dialect)}>
                            <div>
                                <label class="fs12 mb-0"><input type="checkbox" value="" checked={translation.complete[dialect.lang.id]} onchange={(event) => toggleDialect(translation, dialect, event.currentTarget.checked)}>{dialect.lang.name}</label>
                                <a title={$t('see_all_variations')} onclick={() => (translation.unfolded[dialect.lang.id] = !translation.unfolded[dialect.lang.id])}><i class="material-icons me-0">list</i></a>
                            </div>
                            {#each dialect.items as item (item.id)}
                                <div class:d-none={!translation.unfolded[dialect.lang.id]}>
                                    {@render code(translation, index, item, item.lang_code)}
                                    {#if item.short_code}
                                        {@render code(translation, index, item, item.short_code)}
                                    {/if}
                                </div>
                            {/each}
                        </div>
                    {/each}
                </div>
            </div>

            <div class="form-group">
                <label for="{content_name}_{index}">{label}</label>
                {#if bbcode === 'true'}
                    <BBCodeToolbar selector="#{content_name}_{index}" />
                {/if}
                {#if type === 'textarea'}
                    <textarea class="form-control" rows={rows || null} placeholder={placeholder || null} id="{content_name}_{index}" name="{content_name}[{index}]" {@attach model(translation, 'content')}></textarea>
                {:else}
                    <input type="text" class="form-control form-control-sm" placeholder={placeholder || null} id="{content_name}_{index}" name="{content_name}[{index}]" {@attach model(translation, 'content')}>
                {/if}
            </div>
        </div>
    {/each}
{/if}
