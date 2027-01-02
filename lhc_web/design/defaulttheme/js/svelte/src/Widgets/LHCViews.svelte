<svelte:options customElement={{tag: 'lhc-views', shadow: 'none'}}/>

<script>
    /** Saved searches of an operator, the opened one is updated live. */
    import { onDestroy, onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON } from '../lib/component.js';

    let {
        // View to open, the first one is opened otherwise
        default_view = '',
        // Icons of view types: { <scope>: [<material icon>] }
        scope_icons = '{}'
    } = $props();

    const VIEWS_INTERVAL = 5000;
    const LIST_INTERVAL = 20000;

    const { t, initTranslations } = createI18n('bo_views');

    let ready = $state(false);
    let views = $state([]);
    let invites = $state(0);
    let current = $state({ id: null, page: 1 });
    let icons = $state({});

    let content;
    let timers = [];

    onMount(async () => {
        icons = parseJSON(scope_icons, {});
        await componentReady($host(), initTranslations, () => (ready = true));

        ee.addListener('views.updateViews', fetchViews);
        await fetchViews();

        if (views.length > 0) {
            openView(views.find((view) => view.id == default_view) ?? views[0]);
        }

        timers = [setInterval(() => fetchViews('views/updateviews'), VIEWS_INTERVAL), setInterval(updateList, LIST_INTERVAL)];
    });

    onDestroy(() => {
        timers.forEach(clearInterval);
        ee.removeListener('views.updateViews', fetchViews);
    });

    /** Response of the back office, null if the request has failed. A polling request is just repeated later. */
    async function request(url, method = 'GET') {
        try {
            const response = await fetch(url, { method, headers: { Accept: 'application/json', 'X-CSRFToken': confLH.csrf_token } });
            const text = response.ok ? await response.text() : '';
            const data = text === '' ? null : JSON.parse(text);
            if (data?.error_url) {
                document.location = data.error_url;
                return null;
            }
            return data;
        } catch (e) {
            return null;
        }
    }

    async function fetchViews(url = 'views/loadinitialdata') {
        const data = await request(WWW_DIR_JAVASCRIPT + url);
        if (data?.views) {
            views = data.views;
            invites = data.invites;
        }
    }

    function setTotal(id, total) {
        const view = views.find((view) => view.id == id);
        if (view) {
            view.total_records = total;
        }
    }

    async function openView(view) {
        // Page is not reloaded, stop updating chats opened from the previous view
        [...lhinst.chatsSynchronising].forEach((chat) => lhinst.removeSynchroChat(chat));

        current = { id: view.id, page: 1 };
        const data = await request(WWW_DIR_JAVASCRIPT + 'views/loadview/' + view.id);
        if (data && current.id == data.view_id) {
            content.innerHTML = data.body;
            setTotal(data.view_id, data.total_records);
        }
    }

    /** Reloads only the list, chats can be opened in the other tabs. */
    async function loadPage(url) {
        if (url.includes('(page)')) {
            url = url.replace('(page)', '(mode)/list/(page)');
        } else {
            url = url.replace(/\?$/, '') + '/(mode)/list';
        }
        const data = await request(url);
        const list = document.getElementById('view-content-list');
        if (list && data && current.id == data.view_id) {
            list.innerHTML = data.body;
            setTotal(data.view_id, data.total_records);
        }
    }

    function updateList() {
        if (current.id !== null) {
            loadPage(WWW_DIR_JAVASCRIPT + 'views/loadview/' + current.id + '/(page)/' + current.page);
        }
    }

    function contentClicked(event) {
        const page = event.target.closest('.page-link');
        if (page) {
            event.stopPropagation();
            event.preventDefault();
            const href = page.getAttribute('href');
            if (href && href !== '#') {
                current.page = href.match(/\(page\)\/(\d+)/)?.[1] ?? 1;
                loadPage(href);
            }
            return;
        }

        const secured = event.target.closest('a.csfr-required');
        if (secured && !secured.dataset.secured) {
            secured.setAttribute('href', secured.getAttribute('href') + '/(csfr)/' + confLH.csrf_token);
            secured.dataset.secured = 1;
        }
    }

    function changePassiveMode(view) {
        view.passive = !view.passive;
        request(WWW_DIR_JAVASCRIPT + 'views/updatepassivemode/' + view.id, 'POST');
    }

    async function deleteView(view) {
        if (!confirm('Are you sure?')) {
            return;
        }
        await request(WWW_DIR_JAVASCRIPT + 'views/deleteview/' + view.id, 'POST');
        views = views.filter((item) => item.id != view.id);
        if (current.id == view.id) {
            current = { id: null, page: 1 };
        }
        if (views.length > 0) {
            openView(views[0]);
        }
    }

    const reveal = (url, options = {}) => lhc.revealModal({ ...options, url: WWW_DIR_JAVASCRIPT + url });
</script>

{#if ready}
<div class="row">
    <div translate="no" class="col chats-column view-chat-column border-right pe-0 ps-0">
        <div class="w-100 d-flex flex-column flex-grow-1">
            <table class="table table-sm mb-0 table-small">
                <thead>
                    <tr>
                        <th width="99%"><span title="Name" class="material-icons">saved_search</span> {$t('my_views')}</th>
                        <th width="1%" nowrap="nowrap">
                            {#if invites > 0}
                                <a onclick={() => reveal('views/acceptinvites')} class="blink-ani text-danger" title={$t('shared_views')}><span class="material-icons">share</span>{invites}</a>
                            {/if}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {#each views as view (view.id)}
                        {@const opened = view.id == current.id}
                        {@const updated = view.updated_ago || '0 s.'}
                        <tr>
                            <td>
                                <div class="p-1 fs13" title={view.description}>
                                    <a class="d-block" class:fw-bold={opened} onclick={() => openView(view)}>
                                        {#if opened}
                                            <span title="{$t('live_updating')}, {updated}" class="float-end text-muted material-icons">update</span>
                                        {:else}
                                            <span class="float-end text-muted fs12" title={$t('updated_ago')}>{updated}</span>
                                            {#if view.passive}
                                                <span title={$t('view_is_passive')} class="text-warning material-icons float-end ms-2">timer</span>
                                            {/if}
                                        {/if}
                                        {#each icons[view.scope] ?? [] as icon}<span class="material-icons">{icon}</span>{/each}
                                        {view.name}&nbsp;{#if view.total_records > 0}<span class="badge pb-1 fw-normal bg-secondary">({view.total_records})</span>{/if}
                                    </a>
                                </div>
                            </td>
                            <td nowrap>
                                <div class="btn-group">
                                    <i class="material-icons settings text-muted fs14" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="true">menu</i>
                                    <div class="dropdown-menu py-0 fs13">
                                        <a class="dropdown-item text-muted action-image px-2" onclick={() => reveal('views/shareview/' + view.id)}><span class="material-icons">share</span>{$t('share')}</a>
                                        <a class="dropdown-item text-muted px-2" href="{WWW_DIR_JAVASCRIPT}views/edit/{view.id}"><span class="material-icons">mode_edit</span>{$t('edit')}</a>
                                        <a class="dropdown-item text-muted px-2" onclick={() => reveal('views/exportview/' + view.id, { title: 'Export', height: 350, backdrop: true })}><span class="material-icons">file_download</span>{$t('export')}</a>
                                        <a class="dropdown-item text-muted px-2" onclick={() => changePassiveMode(view)}>
                                            {#if view.passive}
                                                <span title={$t('view_passive_help')}><span class="material-icons">timer</span>{$t('make_active')}</span>
                                            {:else}
                                                <span title={$t('view_active_help')}><span class="material-icons">timelapse</span>{$t('make_passive')}</span>
                                            {/if}
                                        </a>
                                        <div class="dropdown-divider"></div>
                                        <a class="dropdown-item text-muted px-2" onclick={() => deleteView(view)}><span class="material-icons">delete</span>{$t('delete')}</a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    </div>
    <!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_static_element_interactions -->
    <div class="col" id="view-content" bind:this={content} onclick={contentClicked}>...</div>
</div>
{/if}
