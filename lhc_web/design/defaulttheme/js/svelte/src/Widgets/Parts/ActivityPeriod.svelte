<script>
    /**
     * Activity period of a replaceable variable (`named`, plain form fields) or of one of its combinations.
     */
    import { model } from '../../lib/model.svelte.js';

    let { target, options, t, named = false } = $props();

    // erLhcoreClassModelCannedMsg::REP_*
    const REP_NO = '0', REP_DAILY = '1', REP_PERIOD = '2', REP_PERIOD_REP = '3';
</script>

{#snippet moment(key, type)}
    {#if named}
        <input class="form-control form-control-sm" name={key} {type} value={target[key]} />
    {:else}
        <input class="form-control form-control-sm" {@attach model(target, key)} {type} />
    {/if}
{/snippet}

<p>{t('activity_period_help')}</p>

<ul>
    <li>{t('work_hours_help')}</li>
    <li>{t('your_time_zone')} - <b>{options.time_zone}</b> <b>[{options.time}]</b></li>
</ul>

<div class="row">
    <div class="col-6">
        <label>{t('period_type')}</label>
        <select class="form-control form-control-sm" name={named ? 'repetitiveness' : null} {@attach model(target, 'cannedRepeatPeriod')}>
            <option value={REP_NO}>{t('not_active')}</option>
            <option value={REP_DAILY}>{t('week_day')}</option>
            <option value={REP_PERIOD}>{t('one_time_period')}</option>
            <option value={REP_PERIOD_REP}>{t('annually')}</option>
        </select>
    </div>
    <div class="col-6">
        <div class="form-group">
            <label>{t('variable_time_zone')}</label>
            <select name={named ? 'time_zone' : null} {@attach model(target, 'time_zone')} class="form-control form-control-sm">
                <option value="">[[{t('application_default_time_zone')}]]</option>
                {#each options.time_zones as zone}
                    <option value={zone}>{zone}</option>
                {/each}
            </select>
            <p><small><i>{t('time_zone_help')}</i></small></p>
        </div>
    </div>
</div>

<div class="pt-2 date-range-{REP_PERIOD} date-range-{REP_PERIOD_REP}" class:d-none={target.cannedRepeatPeriod != REP_PERIOD && target.cannedRepeatPeriod != REP_PERIOD_REP}>

    <p class="text-muted" class:d-none={target.cannedRepeatPeriod != REP_PERIOD_REP}><small>{t('annually_help')}</small></p>

    <div class="row">
        <div class="col-3">
            <div class="form-group">
                <label>{t('active_from')}</label>
                {@render moment('active_from', 'datetime-local')}
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-3">
            <div class="form-group">
                <label>{t('active_to')}</label>
                {@render moment('active_to', 'datetime-local')}
            </div>
        </div>
    </div>
</div>

<div class="pt-2 date-range-{REP_DAILY}" class:d-none={target.cannedRepeatPeriod != REP_DAILY}>
    {#each Object.entries(options.week_days) as [day, title] (day)}
        <div class="row">
            <div class="col-12">
                <label><input type="checkbox" {@attach model(target, 'OnlineHoursDayActive' + day)} name={day} value="1" /> {title}</label>
                <div class="row" class:d-none={!target['OnlineHoursDayActive' + day]}>
                    <div class="col-3">
                        <div class="form-group">
                            <label>{t('time_from')}</label>
                            {@render moment(day + 'StartTime', 'time')}
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="form-group">
                            <label>{t('time_to')}</label>
                            {@render moment(day + 'EndTime', 'time')}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    {/each}
</div>
