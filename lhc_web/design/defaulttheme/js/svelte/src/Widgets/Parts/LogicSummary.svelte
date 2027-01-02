<script>
    /** How AND / OR conditions are grouped, e.g. `( 1. or 2. ) and 3.` */
    let { items, or = 'OR', success = 'Success', color = 'bg-success' } = $props();

    // Type 4 is "Start of OR", it has no logic of its own.
    const isOr = (item) => item?.type == 4;

    const opens = (index) => items[index].logic == 'or' && (index == 0 || items[index - 1].logic == 'and' || !items[index - 1].logic);
    const closes = (index) => items[index].logic == 'and' && items[index - 1]?.logic == 'or';
    const separator = (index) =>
        items[index].logic == 'or' ? ' or ' : !isOr(items[index]) && index + 1 != items.length && !isOr(items[index + 1]) ? ' and ' : '';
</script>

{#each items as item, index}
    <span>
        {opens(index) ? ' ( ' : ''}{#if !isOr(item)}<span class="badge" class:bg-success={!item.exclude} class:bg-danger={item.exclude}>{index + 1}.</span>{/if}{closes(index) ? ' ) ' : ''}
        {separator(index)}
        {#if isOr(item)}<span class="mt-1 p-2 mb-1 badge bg-info fs14 d-block">{or}</span>{/if}
    </span>
{/each}
<span class="mt-1 mb-1 p-2 badge fs14 d-block {color}">{success}</span>
