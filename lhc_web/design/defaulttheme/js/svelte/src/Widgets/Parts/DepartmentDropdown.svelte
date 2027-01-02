<script>
    // Same dropdown erLhcoreClassRenderHelper::renderMultiDropdown() renders, for a single department.
    import { tick } from 'svelte';
    import { model } from '../../lib/model.svelte.js';

    let { departments, object, key, name, label, change = null } = $props();

    function dropdown(node) {
        // Button shows the chosen department, it has to be checked by then.
        tick().then(() => jQuery(node).makeDropdown());
    }
</script>

<div class="btn-block-department" data-limit="1" {@attach dropdown}>
    <ul class="nav">
        <li class="dropdown w-100">
            <button type="button" class="btn btn-light btn-block btn-sm dropdown-toggle btn-department-dropdown" data-bs-toggle="dropdown" aria-expanded="false">{label}</button>
            <ul class="dropdown-menu" role="menu">
                <li class="btn-block-department-filter position-relative">
                    <input data-scope={name} type="text" class="form-control input-sm w-100 shadow-none" value="" />
                    <div class="selected-items-filter"></div>
                </li>
                <li class="dropdown-result">
                    <ul class="list-unstyled dropdown-lhc">
                        <li data-stoppropagation="true" class="search-option-item fw-bold"><label><input class="me-1" {@attach model(object, key, { change })} type="radio" name="selector-{name}" value="0">Any</label></li>
                        {#each departments as department (department.id)}
                            <li data-stoppropagation="true" class="search-option-item"><label><input title={department.id} class="me-1" {@attach model(object, key, { change })} type="radio" name="selector-{name}" value={department.id}>{department.name}</label></li>
                        {/each}
                    </ul>
                </li>
            </ul>
        </li>
    </ul>
</div>
