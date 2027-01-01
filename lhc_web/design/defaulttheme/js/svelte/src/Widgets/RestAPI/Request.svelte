<script>
    /** Tabs of a single request. */
    import { model } from '../../lib/model.svelte.js';
    import { OPERATORS, addRow, onTab, removeRow } from '../../lib/restapi.js';
    import Output from './Output.svelte';
    import Rows from './Rows.svelte';
    import Secret from './Secret.svelte';

    let { t, request, index, spelling, clone, remove } = $props();

    const VARIABLES = 'https://doc.livehelperchat.com/docs/bot/rest-api#replaceable-variables';
    const CONVERTED = 'mp3_m4a,tgs,file_api,image_api,video_api';

    const tabs = [
        ['params-rest', /* t */ 'params'],
        ['authorization-rest', /* t */ 'authorization'],
        ['headers-rest', /* t */ 'headers'],
        ['body-rest', /* t */ 'body'],
        ['userparams-rest', /* t */ 'user_parameters'],
        ['outputrest-rest', /* t */ 'output_parsing'],
        ['conditions-rest', /* t */ 'conditions'],
        ['remote-msg', /* t */ 'remote_message_id'],
        ['polling', /* t */ 'polling'],
        ['streaming', /* t */ 'streaming']
    ];

    // Address of the page remembers the last opened tab
    const remembered = tabs.find(([id]) => new RegExp('^#(!#|/)?' + id + '-' + index + '$').test(window.location.hash));

    let tab = $state(remembered?.[0] ?? tabs[0][0]);

    // First combination is shown after the opened one was deleted
    let chosenOutput = $state(0);
    let outputs = $derived(request.output ?? []);
    let activeOutput = $derived(chosenOutput < outputs.length ? chosenOutput : 0);

    function openTab(link) {
        tab = link.dataset.tab;
        history.replaceState(null, null, link.hash);
    }

    function removeOutput(position) {
        request.output.splice(position, 1);
        if (position < activeOutput) {
            chosenOutput = activeOutput - 1;
        } else if (position === activeOutput) {
            chosenOutput = 0;
        }
    }
</script>

{#snippet text(key, label, placeholder = null)}
    <div class="form-group">
        <label>{$t(label)}</label>
        <input type="text" class="form-control form-control-sm" {@attach model(request, key)} {placeholder}>
    </div>
{/snippet}

{#snippet variablesHelp()}
    &nbsp;<a href={VARIABLES} target="_blank"><i class="material-icons">help</i></a>
{/snippet}

<div class="mt-2">
    <button type="button" class="btn btn-danger btn-sm mt-2" onclick={remove}><span class="material-icons">delete</span>{$t('delete')}</button>
    <button type="button" class="btn btn-secondary btn-sm mt-2" onclick={clone}><span class="material-icons">content_copy</span>{$t('clone')}</button>

    <div class="row">
        <div class="col-6">
            <div class="form-group">
                <label><b>{$t('name_of_the_request')}</b></label>
                <input type="text" class="form-control form-control-sm" {@attach model(request, 'name')}>
            </div>
        </div>
        <div class="col-6">
            <div class="form-group">
                <label>{$t('tab_position')}</label>
                <input type="number" class="form-control form-control-sm" {@attach model(request, 'position', { event: 'blur' })} placeholder="0">
            </div>
        </div>
        <div class="col-6">
            <div class="row">
                <div class="col-6">
                    <div class="form-group">
                        <label>{$t('method')}</label>
                        <select class="form-control form-control-sm" {@attach model(request, 'method')}>
                            {#each ['GET', 'POST', 'PUT', 'DELETE'] as method}
                                <option value={method}>{method}</option>
                            {/each}
                        </select>
                    </div>
                </div>
                <div class="col-6">
                    <div class="form-group">
                        <label>{$t('protocol')}</label>
                        <select class="form-control form-control-sm" {@attach model(request, 'http_protocol')}>
                            <option value="">Auto</option>
                            <option value="2">CURL_HTTP_VERSION_1_1</option>
                            <option value="3">CURL_HTTP_VERSION_2_0</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6">
            {@render text('suburl', 'sub_url')}
        </div>
        <div class="col-6">
            <div class="form-group">
                <label>{$t('maximum_execution_time')}</label>
                <input type="number" max="360" min="1" class="form-control form-control-sm" {@attach model(request, 'max_execution_time')} placeholder="10">
            </div>
        </div>
        <div class="col-6">
            <div class="form-group">
                <label><input type="checkbox" {@attach model(request, 'split_into_parts')}>&nbsp;{$t('split_message')}</label>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs nav-tabs-bold mb-2" role="tablist" {@attach onTab(openTab)}>
        {#each tabs as [id, title] (id)}
            <li role="presentation" class="nav-item"><a class="nav-link" class:active={tab === id} href="#{id}-{index}" data-tab={id} aria-controls="{id}-{index}" role="tab" data-bs-toggle="tab">{$t(title)}</a></li>
        {/each}
    </ul>

    <div class="tab-content">
        <div role="tabpanel" class="tab-pane" class:active={tab === 'params-rest'} id="params-rest-{index}">
            <p>{$t('message_placeholder_help')}{@render variablesHelp()}</p>
            <Rows {t} {request} name="query" />
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'authorization-rest'} id="authorization-rest-{index}">
            <p>{$t('authorization_help')}</p>

            <div class="form-group">
                <label>{$t('authorization_method')}</label>
                <select class="form-control form-control-sm" {@attach model(request, 'authorization')}>
                    <option value="">{$t('skip')}</option>
                    <option value="basicauth">Basic Auth</option>
                    <option value="NTLMauth">NTLM Auth</option>
                    <option value="bearer">Bearer token</option>
                    <option value="apikey">API Key</option>
                </select>
            </div>

            {#if request.authorization === 'basicauth' || request.authorization === 'NTLMauth'}
                <div class="row">
                    <div class="col-6">
                        <label>{$t('username')}</label>
                        <input type="text" autocomplete="new-password" class="form-control form-control-sm" {@attach model(request, 'auth_username')} placeholder="Username">
                    </div>
                    <div class="col-6">
                        <Secret {t} {request} name="auth_password" label={$t('password')} placeholder="Password" clear={$t('clear_stored_password')} />
                    </div>
                </div>
            {:else if request.authorization === 'bearer'}
                <Secret {t} {request} name="auth_bearer" label={$t('token')} placeholder="Token" clear={$t('clear_stored_token')} />
            {:else if request.authorization === 'apikey'}
                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <label>{$t('api_key_location')}</label>
                            <select class="form-control form-control-sm" {@attach model(request, 'api_key_location')}>
                                <option value="header">{$t('header')}</option>
                                <option value="queryparams">{$t('query_params')}</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-6">
                        <label>{$t('key')}</label>
                        <input type="text" autocomplete="new-password" class="form-control form-control-sm" {@attach model(request, 'auth_api_key_name')} placeholder="Key">
                    </div>
                    <div class="col-6">
                        <Secret {t} {request} name="auth_api_key_key" label={$t('api_key')} placeholder="API Key" clear={$t('clear_stored_api_key')} />
                    </div>
                </div>
            {/if}
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'headers-rest'} id="headers-rest-{index}">
            <Rows {t} {request} name="header" />
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'conditions-rest'} id="conditions-rest-{index}">
            <p>{$t('conditions_help')}</p>

            <button type="button" class="btn btn-secondary btn-xs" onclick={() => addRow(request, 'conditions')}>{$t('add_condition')}</button>

            {#each request.conditions ?? [] as condition (condition)}
                <div class="row mt-2">
                    <div class="col-4">
                        <input type="text" class="form-control form-control-sm" {@attach model(condition, 'key')} placeholder="Key">
                    </div>
                    <div class="col-2">
                        <div class="form-group">
                            <select class="form-control form-control-sm" {@attach model(condition, 'success_condition')}>
                                <option value="">{$t('check_for_presence_of_variable')}</option>
                                {#each OPERATORS as operator (operator.value)}
                                    <option value={operator.value}>{operator.sign ?? $t(operator.label)}</option>
                                {/each}
                                <option value="contains">{$t('contains')}</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-4">
                        <input type="text" class="form-control form-control-sm" {@attach model(condition, 'value')} placeholder="Value">
                    </div>
                    <div class="col-1">
                        <button type="button" class="btn btn-danger d-block w-100 btn-xs" onclick={() => removeRow(request.conditions, condition)}>-</button>
                    </div>
                </div>
            {/each}
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'body-rest'} id="body-rest-{index}">
            <div class="form-group">
                <label>{$t('request_body')}</label>
                <select class="form-control form-control-sm" {@attach model(request, 'body_request_type')}>
                    <option value="">{$t('none')}</option>
                    <option value="raw">{$t('body_raw')}</option>
                    <option value="form-data">{$t('body_form_data')}</option>
                    <option value="form-data-urlencoded">{$t('body_form_urlencoded')}</option>
                </select>
            </div>

            <label><input type="checkbox" disabled={!spelling} {@attach model(request, 'check_word')}>&nbsp;{$t('check_word_syntax')}
                <p><small><i>You have to have <span class="badge bg-secondary">aspel</span> php extension installed. Also appropriate dictionary is required.</i></small></p>
            </label>

            <div class="form-group">
                <label>{$t('skip_if_variable_empty')} <a href="https://doc.livehelperchat.com/docs/bot/rest-api#do-not-send-a-request-if-this-variable-is-empty" target="_blank"><i class="material-icons">help</i></a></label>
                <input type="text" class="form-control form-control-sm" {@attach model(request, 'check_not_empty')}>
            </div>

            {#if request.body_request_type === 'raw'}
                <div class="row">
                    <div class="col-6">
                        <div class="form-group">
                            <label>{$t('request_body')}</label>
                            <select class="form-control form-control-sm" {@attach model(request, 'body_request_type_content')}>
                                <option value="">Text</option>
                                <option value="text">Text (text/plain)</option>
                                <option value="json">JSON (application/json)</option>
                                <option value="js">Javascript (application/javascript)</option>
                                <option value="appxml">XML (application/xml)</option>
                                <option value="textxml">XML (text/xml)</option>
                                <option value="texthtml">HTML (text/html)</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-6 pt-2">
                        <label><input type="checkbox" {@attach model(request, 'switch_form_data')}>&nbsp;{$t('switch_to_form_data')}</label>
                        <p><small><i>{$t('switch_to_form_data_help')}</i></small></p>
                    </div>
                </div>
                <div class="form-group">
                    <label>{$t('request_body_help')}{@render variablesHelp()}</label>
                    <textarea rows="10" class="form-control form-control-sm" {@attach model(request, 'body_raw')}></textarea>
                </div>

                <hr>
                {@render text('suburl_file', 'sub_url_for_file')}
                <div class="form-group">
                    <label>{$t('file_body_help')}</label>
                    <textarea rows="10" class="form-control form-control-sm" {@attach model(request, 'body_raw_file')}></textarea>
                </div>
                <div class="form-group">
                    <label>{$t('file_api_help')} E.g {CONVERTED}</label>
                    <input type="text" class="form-control form-control-sm" {@attach model(request, 'suburl_file_convert')} placeholder={CONVERTED}>
                </div>
                <div class="form-group">
                    <label>{$t('file_api_exclude_extensions')} E.g tgs,webp</label>
                    <input type="text" class="form-control form-control-sm" {@attach model(request, 'suburl_file_skip_ext')} placeholder="tgs,webp">
                </div>
            {:else if request.body_request_type === 'form-data' || request.body_request_type === 'form-data-urlencoded'}
                <p>{$t('message_placeholder_help')}{@render variablesHelp()}</p>
                <Rows {t} {request} name="postparams" />
            {/if}
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'userparams-rest'} id="userparams-rest-{index}">
            <div class="form-group">
                <p>{$t('user_params_help')}</p>

                <button type="button" class="btn btn-secondary btn-xs" onclick={() => addRow(request, 'userparams')}>{$t('add_param')}</button>

                <hr>

                {#each request.userparams ?? [] as param (param)}
                    <div class="mt-2">
                        <button type="button" class="btn btn-danger btn-xs" onclick={() => removeRow(request.userparams, param)}>{$t('delete')}</button>

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label>{$t('location')}</label>
                                    <select class="form-control form-control-sm" {@attach model(param, 'location')}>
                                        <option value="">{$t('query')}</option>
                                        <option value="post_param">{$t('body_post_param')}</option>
                                        <option value="body_param">{$t('body_param')}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-6">
                                <label>{$t('name')}</label>
                                <input type="text" class="form-control form-control-sm" {@attach model(param, 'value')} placeholder={$t('name_visible_in_trigger')}>
                            </div>
                            <div class="col-6">
                                <label>{$t('location_key')}</label>
                                <input type="text" class="form-control form-control-sm" {@attach model(param, 'key')} placeholder={$t('location_key_help')}>
                            </div>
                        </div>
                    </div>
                {/each}
            </div>
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'outputrest-rest'} id="outputrest-rest-{index}">
            <p>{$t('output_help')} <a target="_blank" class="material-icons" href="https://doc.livehelperchat.com/docs/bot/rest-api#output-parsing">help</a></p>

            <button type="button" class="btn btn-secondary btn-xs" onclick={() => addRow(request, 'output')}>{$t('add_combination')}</button>

            {#if outputs.length > 0}
                <ul class="nav nav-tabs nav-tabs-bold mt-3" role="tablist" {@attach onTab((link) => (chosenOutput = Number(link.dataset.output)))}>
                    {#each outputs as output, position (output)}
                        <li role="presentation" class="nav-item">
                            <a class="nav-link" class:active={position === activeOutput} href="#output-combination-{index}-{position}" data-output={position} aria-controls="output-combination-{index}-{position}" role="tab" data-bs-toggle="tab">{output.success_name || $t('output') + ' ' + (position + 1)}</a>
                        </li>
                    {/each}
                </ul>

                <div class="tab-content">
                    {#each outputs as output, position (output)}
                        <div role="tabpanel" class="tab-pane" class:active={position === activeOutput} id="output-combination-{index}-{position}">
                            <Output {t} {output} remove={() => removeOutput(position)} />
                        </div>
                    {/each}
                </div>
            {/if}
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'remote-msg'} id="remote-msg-{index}">
            <p>{$t('remote_message_id_help')}</p>
            <input type="text" class="form-control form-control-sm" {@attach model(request, 'remote_message_id')} placeholder="messages:0:id">
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'polling'} id="polling-{index}">
            <div class="row">
                <div class="col-6">
                    <label>{$t('polling_repeat_times')}</label>
                    <input type="number" class="form-control form-control-sm" {@attach model(request, 'polling_n_times')} placeholder="0" min="0" max="10">
                </div>
                <div class="col-6">
                    <label>{$t('polling_delay')}</label>
                    <input type="number" class="form-control form-control-sm" {@attach model(request, 'polling_n_delay')} placeholder="1" min="1" max="5">
                </div>
                <div class="col-6">
                    <label class="d-block"><input type="checkbox" {@attach model(request, 'polling_no_delay_first')}> {$t('polling_no_first_delay')}</label>
                </div>
            </div>
        </div>

        <div role="tabpanel" class="tab-pane" class:active={tab === 'streaming'} id="streaming-{index}">
            <div class="form-group">
                <label class="d-block"><input type="checkbox" {@attach model(request, 'streaming_request')}> {$t('this_is_a_streaming_request')}</label>
                <p class="text-muted"><small>{$t('streaming_help')}</small></p>
            </div>

            <div class="form-group">
                <label class="d-block">{$t('streaming_event_type_field')}</label>
                <input type="text" class="form-control form-control-sm" {@attach model(request, 'streaming_event_type_field')} placeholder="event">
                <p class="text-muted"><small>{$t('streaming_event_field_help')}</small></p>
            </div>

            <div class="form-group">
                <label class="d-block">{$t('stream_row_start_pattern')}</label>
                <input type="text" class="form-control form-control-sm" {@attach model(request, 'streaming_sse_start')} placeholder={'data: {'}>
                <p class="text-muted"><small>{$t('streaming_row_start_help')}</small></p>
            </div>
        </div>
    </div>
</div>
