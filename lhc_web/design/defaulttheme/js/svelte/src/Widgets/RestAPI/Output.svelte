<script>
    /** Expected response of a request, triggers of a bot are assigned to it. */
    import { model } from '../../lib/model.svelte.js';
    import { OPERATORS } from '../../lib/restapi.js';

    let { t, output, remove } = $props();

    const locations = [
        ['success_location', /* t */ 'response_location_1'],
        ['success_location_2', /* t */ 'response_location_2'],
        ['success_location_3', /* t */ 'response_location_3'],
        ['success_location_4', /* t */ 'response_location_4'],
        ['success_location_5', /* t */ 'response_location_5'],
        ['success_location_6', /* t */ 'response_location_6']
    ];
</script>

{#snippet text(key, label, placeholder)}
    <div class="form-group">
        <label>{$t(label)}</label>
        <input type="text" class="form-control form-control-sm" {@attach model(output, key)} {placeholder}>
    </div>
{/snippet}

{#snippet check(key, label, disabled = false)}
    <label class="d-block"><input type="checkbox" {disabled} {@attach model(output, key)}> {$t(label)}</label>
{/snippet}

{#snippet comparison(number, suffix)}
    {@const operator = output['success_condition' + suffix]}
    <div class="row">
        <div class="col-4">
            <div class="form-group">
                <label>{number}. {$t('output_condition_help')}. {$t('response_location_required')}</label>
                <input type="text" class="form-control form-control-sm" {@attach model(output, 'success_condition_val' + suffix)} placeholder={$t('response_location_help')}>
            </div>
        </div>
        <div class="col-4">
            <div class="form-group">
                <label>{$t('response_comparison')}</label>
                <select class="form-control form-control-sm" {@attach model(output, 'success_condition' + suffix)}>
                    <option value="">{$t('choose')}</option>
                    {#each OPERATORS as { value, sign, label } (value)}
                        <option {value}>{sign ?? $t(label)}</option>
                    {/each}
                    <option value="notempty">{$t('not_empty')}</option>
                </select>
            </div>
        </div>
        {#if operator && operator !== 'notempty'}
            <div class="col-4">
                {@render text('success_compare_value' + suffix, 'comparison_value', $t('value_to_compare'))}
            </div>
        {/if}
    </div>
{/snippet}

<div class="mt-2">
    <h5>
        <button type="button" class="btn btn-danger btn-xs" onclick={remove}>{$t('delete')}</button>
        {$t('expected_output_definition')}
    </h5>

    <div class="row">
        <div class="col-6">
            {@render text('success_name', 'name', $t('name'))}
        </div>
        <div class="col-6">
            {@render text('output_priority', 'output_priority', $t('priority'))}
        </div>
    </div>

    <div class="row">
        <div class="col-6">
            {@render text('success_header', 'http_status_code', $t('http_status_code_example'))}
        </div>
        <div class="col-6">
            <div class="form-group">
                <label>Response format</label>
                <select class="form-control form-control-sm" {@attach model(output, 'format')}>
                    <option value="">JSON</option>
                    <option value="xml">XML</option>
                </select>
            </div>
        </div>
    </div>

    <div class="row">
        {#each locations as [key, label] (key)}
            <div class="col-4">
                {@render text(key, label, $t('response_location_all_help'))}
            </div>
        {/each}
    </div>

    {@render text('success_location_meta', 'meta_msg_location', 'response:msg')}

    <h6>{$t('preg_replace_rules')}</h6>
    <textarea class="form-control form-control-sm" {@attach model(output, 'success_preg_replace')} placeholder={$t('preg_replace_rules_help')}></textarea>

    <h6>{$t('custom_event')}</h6>

    <div class="input-group input-group-sm">
        <div class="input-group-text">chat.genericbot_rest_api_method.</div>
        <input type="text" class="form-control" {@attach model(output, 'method_name')} placeholder="method_name">
        <input type="text" class="form-control" {@attach model(output, 'method_name_args')} placeholder={'E.g {"method":1}'}>
    </div>

    <p><small><i>{$t('custom_event_help')}</i></small></p>

    <h6 class="mt-2">{$t('conditions')}</h6>

    {@render comparison(1, '')}
    {@render comparison(2, '_2')}

    <h6>{$t('streaming_options')}</h6>
    <div class="row">
        <div class="col-12">
            <label>{$t('output_event_type')}</label>
        </div>
        <div class="col-12">
            <input type="text" class="form-control form-control-sm" {@attach model(output, 'streaming_event_type_value')} placeholder="thread.run.created">
        </div>
        <div class="col-6">
            {@render check('stream_content', 'stream_content')}
            <div class="ps-2">
                {@render check('stream_as_html', 'stream_as_html', !output.stream_content)}
                {@render check('save_stream', 'save_stream', !output.stream_content)}
                {@render check('final_match', 'stream_final_match', !output.stream_content)}
            </div>
            {@render check('stream_execute_trigger', 'stream_execute_trigger')}
            {@render check('stream_final', 'stream_final_response')}
            <div class="ps-2">
                {@render check('final_match_stream', 'stream_final_match', !output.stream_final)}
                {@render check('merge_stream_values', 'stream_merge_values', !output.stream_final)}
            </div>
        </div>
    </div>

    <h6>{$t('retry')}</h6>
    {@render check('as_failed_request', 'retry_if_matched')}
</div>
