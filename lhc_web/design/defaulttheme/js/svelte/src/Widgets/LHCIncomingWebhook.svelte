<svelte:options customElement={{tag: 'lhc-incoming-webhook', shadow: 'none'}}/>

<script>
    /** Where the data of a chat is found in the requests of a provider, saved as JSON in the field `input_selector`. */
    import { onMount } from 'svelte';
    import { createI18n } from '../i18n/createI18n.js';
    import { componentReady, parseJSON, setField } from '../lib/component.js';
    import { model } from '../lib/model.svelte.js';

    let { input_selector = 'textarea[name="configuration"]', fileinfo = 'true' } = $props();

    const { t, initTranslations } = createI18n('bo_incoming_webhook');

    const ATTRIBUTE = 'Please provide attribute';
    const CONDITION = 'message_attribute=value expected||message_attribute=value expected';
    const HEADERS = 'Authorization: Bearer {{msg.incoming_webhook.attributes.access_token}}';

    let ready = $state(false);
    let opened = $state(false);
    let conditions = $state({});

    onMount(() => {
        conditions = { ...parseJSON(document.querySelector(input_selector)?.value, {}) };
        if (!Array.isArray(conditions.attr)) {
            conditions.attr = [];
        }
        componentReady($host(), initTranslations, () => (ready = true));
    });

    $effect(() => {
        if (ready) {
            setField(input_selector, $state.snapshot(conditions));
        }
    });

    const IMAGE = {
        download: /* t */ 'download_image',
        body: /* t */ 'image_body',
        headers: HEADERS,
        location: /* t */ 'response_is_image_location',
        considered: /* t */ 'image_message_condition'
    };

    const ATTACHMENT = {
        download: /* t */ 'download_attachment',
        body: IMAGE.body,
        headers: null,
        location: /* t */ 'response_is_file_location',
        considered: /* t */ 'attachment_message_condition'
    };

    const tabs = [
        ['main_message_attributes', /* t */ 'main_attributes'],
        ['text_messages', /* t */ 'text_messages_1'],
        ['text_messages_2', /* t */ 'text_messages_2'],
        ['text_messages_3', /* t */ 'text_messages_3'],
        ['text_messages_4', /* t */ 'text_messages_4'],
        ['button_payload_1', /* t */ 'button_payload_1'],
        ['button_payload_2', /* t */ 'button_payload_2'],
        ['button_payload_3', /* t */ 'button_payload_3'],
        ['attachments', /* t */ 'attachments'],
        ['img-attachments', /* t */ 'images_video_1'],
        ['img-attachments_2', /* t */ 'images_video_2'],
        ['img-attachments_3', /* t */ 'images_video_3'],
        ['img-attachments_4', /* t */ 'images_video_4'],
        ['img-attachments_5', /* t */ 'images_video_5'],
        ['img-attachments_6', /* t */ 'images_video_6'],
        ['msg-delivery-status', /* t */ 'messages_delivery_and_reactions'],
        ['chat_options', /* t */ 'chat_options'],
        ['wh_attributes', /* t */ 'attributes']
    ];

    /** `a=b||c=d` as members of a JSON object. */
    const members = (rules) => (rules ? '"' + rules.replaceAll('=', '":"').replaceAll('||', '",        \n"') + '",' : '');

    let payload = $derived(`{

    ${conditions.messages ? '"' + conditions.messages + '":[' : ''}

        "${conditions.msg_body ?? ''}" : "${$t('expected_message_body')}",

        "${conditions.nick ?? ''}": "${$t('expected_nick')}",

        "${conditions.time ?? ''}": "${$t('unix_timestamp')}",

        "${conditions.chat_id ?? ''}": "${$t('unique_chat_id')}",

        ${members(conditions.msg_cond)}

    ${conditions.messages ? ']' : ''}

    ${members(conditions.main_cond)}

}`);
</script>

{#snippet text(key, label, placeholder = null, title = null)}
    <div class="form-group">
        <label>{$t(label)}</label>
        <input type="text" class="form-control form-control-sm" {placeholder} {title} {@attach model(conditions, key)}>
    </div>
{/snippet}

{#snippet area(key, label, placeholder = null, rows = null)}
    <div class="form-group">
        <label>{$t(label)}</label>
        <textarea class="form-control form-control-sm" {placeholder} {rows} {@attach model(conditions, key)}></textarea>
    </div>
{/snippet}

{#snippet check(key, label)}
    <div class="form-group">
        <label><input type="checkbox" {@attach model(conditions, key)}> {$t(label)}</label>
    </div>
{/snippet}

{#snippet textMessages(id, suffix)}
    <div role="tabpanel" class="tab-pane form-group" {id}>
        {@render area('msg_body' + suffix, 'message_body_content')}
        {@render text('msg_cond' + suffix, 'text_message_condition', CONDITION)}
        {@render text('msg_cond_op' + suffix, 'operator_message_condition', CONDITION)}
        {@render check('msg_cond_op' + suffix + '_unread', 'operator_message_unread')}
    </div>
{/snippet}

{#snippet buttonPayload(number)}
    <div role="tabpanel" class="tab-pane form-group" id="button_payload_{number}">
        {@render area('msg_btn_body_' + number, 'message_body_content')}
        {@render text('msg_btn_payload_' + number, 'button_payload_location')}
        {@render text('msg_btn_cond_' + number, 'button_payload_condition', CONDITION)}
        <div class="form-group">
            <label>{$t('message_text_starts_with')} E.g bpayload__,trigger__,mycustompayload__</label>
            <input type="text" class="form-control form-control-sm" placeholder="bpayload__,trigger__,mycustompayload__" {@attach model(conditions, 'msg_btn_cond_payload_' + number)}>
        </div>
    </div>
{/snippet}

{#snippet files(id, name, labels)}
    {@const rule = 'msg_cond_' + name}
    <div role="tabpanel" class="tab-pane form-group" {id}>
        {@render area('msg_' + name, 'message_body_content')}
        {@render check('msg_' + name + '_download', labels.download)}
        {@render text(rule + '_array', 'root_element_location', ATTRIBUTE)}
        {@render text(rule + '_body', labels.body, ATTRIBUTE)}
        {@render text(rule + '_file_name', 'file_name_attribute', ATTRIBUTE + '. E.g file_name')}
        {@render text(rule + '_file_size', 'file_size_attribute', ATTRIBUTE + '. E.g file_size')}
        {@render text(rule + '_mime_type', 'mime_type_attribute', ATTRIBUTE + '. E.g type')}
        <h5>{$t('decode_file_options')}</h5>
        {@render text(rule + '_url_decode', 'content_request_url', ATTRIBUTE)}
        {@render area(rule + '_url_decode_content', 'request_content')}
        {@render area(rule + '_url_headers_content', 'request_content_headers', labels.headers)}
        {@render text(rule + '_url_decode_output', 'response_location', ATTRIBUTE)}
        {@render check(rule + '_url_remote_location', labels.location)}
        {@render area(rule + '_url_remote_headers_content', 'remote_request_additional_headers', HEADERS)}
        {#if labels === IMAGE}<hr>{/if}
        {@render text(rule, labels.considered, CONDITION)}
        {@render text(rule + '_op', 'operator_message_condition', CONDITION)}
        {@render check(rule + '_op_unread', 'operator_message_unread')}
    </div>
{/snippet}

{#snippet delivery(name, considered, placeholder)}
    <div class="row">
        <div class="col-6">
            {@render text('msg_delivery_' + name + '_id', 'message_id_location')}
        </div>
        <div class="col-6">
            {@render text('msg_delivery_' + name + '_condition', considered, placeholder)}
        </div>
        <div class="col-6">
            {@render text('msg_delivery_' + name + '_chat_id', 'chat_id_field_location')}
        </div>
        <div class="col-6">
            {@render text('msg_delivery_' + name + '_chat_id_2', 'chat_id_2_field_location')}
        </div>
        <div class="col-12">
            {@render check('msg_delivery_' + name + '_use_msg_id', 'find_chat_by_message_id')}
        </div>
    </div>
{/snippet}

{#if ready}
<div class="form-group">
    <label><input type="checkbox" bind:checked={opened}> {$t('show_integration_information')}</label>
</div>

<ul>
    <li>{$t('fileinfo_detected')} -
        {#if fileinfo === 'true'}
            <span class="badge bg-success">{$t('yes')}</span>
        {:else}
            <span class="badge bg-danger">{$t('fileinfo_missing')}</span>
        {/if}
    </li>
</ul>

<div class:d-none={!opened}>
    <ul class="nav nav-tabs mb-3" role="tablist" data-remember="true">
        {#each tabs as [id, title], index (id)}
            <li role="presentation" class="nav-item"><a href="#{id}" class={index === 0 ? 'nav-link active' : 'nav-link'} aria-controls={id} role="tab" data-bs-toggle="tab">{$t(title)}</a></li>
        {/each}
    </ul>

    <div class="tab-content">
        <div role="tabpanel" class="tab-pane form-group active" id="main_message_attributes">
            <h4>{$t('message_related_attributes')}</h4>
            <div class="row">
                <div class="col-6">
                    {@render text('messages', 'messages_attribute_location')}
                </div>
                <div class="col-6">
                    {@render check('message_direct', 'message_is_direct')}
                </div>
                <div class="col-6">
                    <div class="form-group">
                        <label>{$t('messages_id')}</label>
                        <input type="text" class="form-control form-control-sm" {@attach model(conditions, 'message_id')}>
                        {@render check('message_id_uniq', 'check_message_unique')}
                    </div>
                </div>
                <div class="col-6">
                    {@render text('message_id_reply', 'reply_to_message_id')}
                </div>
                <div class="col-6">
                    {@render text('time', 'time')}
                </div>
            </div>

            <hr>
            <h4>{$t('chat_related_attributes')}</h4>
            <div class="row">
                <div class="col-6">

                    <div class="row">
                        <div class="col-6">
                            {@render text('nick', 'nick')}
                        </div>
                        <div class="col-6">
                            {@render text('nick_pregmatch', 'nick_preg_match_rule', '/(?!^\\d+$)^.+$/is')}
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    {@render text('phone', 'phone')}
                </div>
                <div class="col-6">
                    {@render text('ip', 'ip')}
                </div>
                <div class="col-6">
                    {@render text('country_code', 'country_code')}
                </div>
                <div class="col-6">
                    {@render text('email', 'email')}
                </div>
                <div class="col-6">
                    <div class="row">
                        <div class="col-6">
                            {@render text('chat_id', 'chat_id_field_location')}
                        </div>
                        <div class="col-6">
                            {@render text('chat_id_2', 'chat_id_2_field_location')}
                        </div>

                        <div class="col-12">
                            {$t('switch_chat_id')}
                            <input type="text" class="form-control form-control-sm" {@attach model(conditions, 'chat_id_switch')}>
                        </div>

                        <div class="col-12">
                            {$t('combine_chat_id_fields')}&nbsp;<span class="badge bg-secondary">chat_id__chat_id_2</span>
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="row">
                        <div class="col-6">
                            {@render text('chat_id_preg_rule', 'chat_id_field_replace_rule')}
                        </div>
                        <div class="col-6">
                            {@render text('chat_id_preg_value', 'chat_id_field_replace_value')}
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-6">
                    {@render text('main_cond', 'general_conditions', 'main attribute=value expected||main.nested.attribute=value1,value2')}
                </div>
                <div class="col-6">
                    {@render text('add_field_value', 'additional_field_location')}
                </div>
                <div class="col-6">
                    {@render text('add_field_2_value', 'invisible_additional_field')}
                </div>
                <div class="col-6">
                    {@render text('header_cond', 'header_conditions', 'X-Webhook-Secret=mysecret||Content-Type=application/json')}
                </div>
            </div>

            <hr>
            <h4>{$t('manual_push_message')}</h4>
            <div class="row">
                <div class="col-6">
                    {@render text('chat_id_template', 'chat_id_template', 'E.g {chat_id}@c.us or {chat_id}__{chat_id_2}', '{chat_id}@c.us')}
                </div>

                <div class="col-6">
                    {@render text('add_field_value_placeholder', 'additional_field_placeholder', 'E.g {chat_id_2}')}
                </div>

                <div class="col-6">
                    {@render text('chat_id_name', 'chat_id_name', 'E.g Recipient phone', '{chat_id}@c.us')}
                </div>

                <div class="col-6">
                    {@render text('chat_id_2_name', 'chat_id_2_name', 'E.g {chat_id_2}')}
                </div>
                <div class="col-6">
                    {@render area('chat_id_list', 'dataset_list_for_chat_id', 'One value per row', 5)}
                </div>
                <div class="col-6">
                    {@render area('chat_id_2_list', 'dataset_list_for_chat_id_2', 'One value per row', 5)}
                </div>
            </div>

        </div>

        {@render textMessages('text_messages', '')}
        {@render textMessages('text_messages_2', '_2')}
        {@render textMessages('text_messages_3', '_3')}
        {@render textMessages('text_messages_4', '_4')}

        {@render buttonPayload(1)}
        {@render buttonPayload(2)}
        {@render buttonPayload(3)}

        {@render files('attachments', 'attachments', ATTACHMENT)}
        {@render files('img-attachments', 'img', IMAGE)}
        {@render files('img-attachments_2', 'img_2', IMAGE)}
        {@render files('img-attachments_3', 'img_3', IMAGE)}
        {@render files('img-attachments_4', 'img_4', IMAGE)}
        {@render files('img-attachments_5', 'img_5', IMAGE)}
        {@render files('img-attachments_6', 'img_6', IMAGE)}

        <div role="tabpanel" class="tab-pane form-group" id="msg-delivery-status">
            <h5>Pending</h5>
            <p>This is default status and no conditions are needed</p>

            <h5>Sent</h5>
            {@render delivery('sent', 'text_message_condition', 'message.attribute.location=accepted,processing,sent')}

            <h5>Delivered</h5>
            {@render delivery('delivered', 'text_message_condition', 'message.attribute.location=delivered')}

            <h5>Deleted</h5>
            {@render delivery('deleted', 'For message being considered deleted, message should have attribute value equal to', 'message.attribute.location=deleted')}

            <h5>Read</h5>
            <div class="row">
                <div class="col-6">
                    {@render text('msg_delivery_read_id', 'message_id_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_read_condition', 'text_message_condition', 'message.attribute.location=read')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_read_global', 'mark_all_as_read')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_read_chat_id', 'chat_id_field_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_read_chat_id_2', 'chat_id_2_field_location')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_read_use_msg_id', 'find_chat_by_message_id')}
                </div>
            </div>

            <h5>Rejected</h5>
            {@render delivery('rejected', 'text_message_condition', 'message.attribute.location=rejected')}

            <hr>
            <h5>Text Message edit action</h5>
            <div class="row">
                <div class="col-6">
                    {@render text('msg_delivery_edited_id', 'message_id_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_edited_condition', 'message_edit_condition', 'message.edited_message=__exists__')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_edited_chat_id', 'chat_id_field_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_edited_chat_id_2', 'chat_id_2_field_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_edited_location', 'text_message_new_content_location')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_edited_use_msg_id', 'find_chat_by_message_id')}
                </div>
            </div>

            <h5>React action</h5>
            <div class="row">
                <div class="col-6">
                    {@render text('msg_delivery_reaction_id', 'reacted_message_id_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_reaction_action_id', 'reaction_message_id')}
                </div>
               <div class="col-6">
                    {@render text('msg_delivery_reaction_condition', 'reaction_condition', 'type=reaction')}
               </div>
                <div class="col-6">
                    {@render text('msg_delivery_reaction_location', 'reaction_emoji_location')}
               </div>
                <div class="col-6">
                    {@render text('msg_delivery_reaction_chat_id', 'chat_id_field_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_reaction_chat_id_2', 'chat_id_2_field_location')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_reaction_use_msg_id', 'find_chat_by_message_id')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_reaction_use_emoji', 'reaction_is_unicode')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_reaction_remove_prev', 'remove_previous_reaction')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_reaction_remove_if_empty', 'remove_reaction_if_empty')}
                </div>
            </div>

            <h5>Un-react action</h5>
            <div class="row">
                <div class="col-6">
                    {@render text('msg_delivery_un_reaction_id', 'reacted_message_id_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_un_reaction_action_id', 'reaction_message_id')}
                </div>
               <div class="col-12">
                    {@render text('msg_delivery_un_reaction_condition', 'reaction_condition', 'type=reaction')}
               </div>
                <div class="col-6">
                    {@render text('msg_delivery_un_reaction_chat_id', 'chat_id_field_location')}
                </div>
                <div class="col-6">
                    {@render text('msg_delivery_un_reaction_chat_id_2', 'chat_id_2_field_location')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_un_reaction_use_msg_id', 'find_chat_by_message_id')}
                </div>
                <div class="col-12">
                    {@render check('msg_delivery_un_reaction_use_emoji', 'reaction_is_unicode')}
                </div>
            </div>

        </div>

        <div role="tabpanel" class="tab-pane form-group" id="chat_options">
            <div class="form-group">
                <label>{$t('previous_chat_closed')}</label>
                <select class="form-control form-control-sm" {@attach model(conditions, 'chat_status')}>
                    <option value="">{$t('create_a_new_chat')}</option>
                    <option value="pending">{$t('set_previous_chat_pending')}</option>
                    <option value="active">{$t('set_previous_chat_active')}</option>
                </select>
            </div>
            {@render check('reset_op', 'reset_operator')}
            {@render check('reset_dep', 'reset_department')}
        </div>

        <div role="tabpanel" class="tab-pane form-group" id="wh_attributes">
            <p>{$t('attributes_help')}</p>

            <button type="button" class="btn btn-secondary btn-sm" onclick={() => conditions.attr.push({ key: '', value: '', id: 'temp' + new Date().getTime() })}>{$t('add_parameter')}</button>

            {#each conditions.attr as attribute (attribute)}
                <div class="mt-2">
                    <div class="row">
                        <div class="col-4">
                            <input type="text" class="form-control form-control-sm" {@attach model(attribute, 'key')} placeholder={$t('key')}>
                        </div>
                        <div class="col-4">
                            <input type="text" class="form-control form-control-sm" {@attach model(attribute, 'value')} placeholder={$t('value')}>
                        </div>
                        <div class="col-1">
                            <button type="button" class="btn btn-danger d-block w-100 btn-xs" onclick={() => conditions.attr.splice(conditions.attr.indexOf(attribute), 1)}>-</button>
                        </div>
                    </div>
                </div>
            {/each}
        </div>
    </div>

    <hr>

    <h5>{$t('expected_json_payload')}</h5>

    <pre>{payload}</pre>
</div>
{/if}
