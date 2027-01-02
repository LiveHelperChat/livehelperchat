<svelte:options customElement={{tag: 'lhc-translation-tabs', shadow: 'none'}}/>

<script>
    /** Tabs of the translations of a field, placed in the tab list of the page. Panes are rendered by lhc-translation-fields. */
    import { onMount, tick } from 'svelte';
    import { initTranslations, languageSummary, t, translationGroup } from '../lib/translations.svelte.js';

    let { identifier, open_new = 'true' } = $props();

    let group = $state.raw(null);

    onMount(() => {
        initTranslations().then(() => (group = translationGroup(identifier)));
    });

    async function addTranslation(event) {
        event.preventDefault();
        group.add();
        if (open_new === 'true') {
            await tick();
            jQuery($host()).find('.nav-link[data-bs-toggle="tab"]').last().tab('show');
        }
    }
</script>

{#if group}
    {#each group.translations as translation, index (translation)}
        <li class="nav-item" role="presentation"><a class="nav-link" href="#lang-{identifier}-{index}" aria-controls="lang-{identifier}-{index}" role="tab" data-bs-toggle="tab"><i class="material-icons me-0">&#xE894;</i> [{languageSummary(translation)}]</a></li>
    {/each}
    <li class="nav-item"><a class="nav-link" href="#addlanguage" onclick={addTranslation}><i class="material-icons">&#xE145;</i>{$t('add_translation')}</a></li>
{/if}
