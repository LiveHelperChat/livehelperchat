<svelte:options customElement={{tag: 'lhc-brand-members', shadow: 'none'}}/>

<script>
    /** Departments of a brand and their roles, submitted as department[] and role[<department id>]. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';
    import DepartmentDropdown from './Parts/DepartmentDropdown.svelte';

    let { members = '[]', roles = '{}', departments = '[]' } = $props();

    const { t, initTranslations } = createI18n('bo_brand');

    let ready = $state(false);
    let memberList = $state([]);
    let memberRoles = $state({});
    let departmentList = $state([]);
    let chosen = $state({});
    let departmentNames = $derived(Object.fromEntries(departmentList.map((department) => [department.id, department.name])));

    onMount(() => {
        memberList = parseJSON(members, []).map(String);
        memberRoles = { ...parseJSON(roles, {}) };
        departmentList = parseJSON(departments, []);
        componentReady($host(), initTranslations, () => (ready = true));
    });

    function addMember(id) {
        if (!memberList.includes(id)) {
            memberList.push(id);
            memberRoles[id] = '';
        }
    }

    function deleteMember(id) {
        if (confirm('Are you sure?')) {
            memberList.splice(memberList.indexOf(id), 1);
            delete memberRoles[id];
        }
    }
</script>

{#if ready}
<div class="row">
    <div class="col-12">
        <label>{$t('brand_members')}</label>
    </div>
    <div class="col-4">
        <div class="form-group">
            <DepartmentDropdown departments={departmentList} object={chosen} key="dep_id" name="department_id" label={$t('choose_department')} change={addMember} />
        </div>
    </div>
    <div class="col-8">
        {#each memberList as member (member)}
            <span role="tabpanel" class="badge bg-secondary m-1 action-image">
                {departmentNames[member]} <span onclick={() => deleteMember(member)} title={$t('click_to_remove')} class="material-icons text-warning me-0">delete</span>
                <input type="hidden" name="department[]" value={member}>
                <input type="text" title={$t('role')} name="role[{member}]" {@attach model(memberRoles, member)} placeholder={$t('role')}>
            </span>
        {/each}
    </div>
</div>
{/if}
