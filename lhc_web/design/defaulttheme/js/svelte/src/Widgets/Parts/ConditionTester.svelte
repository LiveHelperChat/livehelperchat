<script>
    /**
     * Tests saved conditions against a chat or a mail.
     *
     * tools: { placeholder, value, buttons: [{ id, label, title, payload | modal }] }, empty if operator can not test
     */
    let { tools } = $props();

    let id = $state(tools?.value ?? '');

    function run(button) {
        if (button.modal) {
            lhc.revealModal({ url: WWW_DIR_JAVASCRIPT + button.modal });
            return;
        }
        jQuery.post(WWW_DIR_JAVASCRIPT + 'genericbot/testpattern/' + id, button.payload, (data) => {
            jQuery('#output-test').html('<pre class="fs11">' + data + '</pre>');
        });
    }
</script>

{#if tools?.placeholder}
    <input type="text" class="form-control form-control-sm" id="test-chat-id" name="chat_id_test" bind:value={id} placeholder={tools.placeholder}>
{/if}
{#each tools?.buttons ?? [] as button}
    <button type="button" id={button.id} class="btn btn-sm btn-secondary" title={button.title} onclick={() => run(button)}>{button.label}</button>
{/each}
