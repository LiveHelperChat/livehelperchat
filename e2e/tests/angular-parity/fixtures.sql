-- Data the parity specs need on top of tests/fixtures/schema.sql, load it into a test database only.

INSERT INTO lh_abstract_proactive_chat_variables (id,name,identifier,store_timeout,filter_val) VALUES
(1,'Viewed pricing','pricing',3600,0),
(2,'Opened basket','basket',600,1);

-- Enough chats for the pages of a saved view
CREATE TEMPORARY TABLE parity_chat AS SELECT * FROM lh_chat WHERE id = 3;
UPDATE parity_chat SET id = 500001, nick = 'Parity 1', status = 1, time = 1776000060, hash = 'parity1';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500002, nick = 'Parity 2', status = 2, time = 1776000120, hash = 'parity2';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500003, nick = 'Parity 3', status = 0, time = 1776000180, hash = 'parity3';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500004, nick = 'Parity 4', status = 1, time = 1776000240, hash = 'parity4';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500005, nick = 'Parity 5', status = 2, time = 1776000300, hash = 'parity5';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500006, nick = 'Parity 6', status = 0, time = 1776000360, hash = 'parity6';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500007, nick = 'Parity 7', status = 1, time = 1776000420, hash = 'parity7';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500008, nick = 'Parity 8', status = 2, time = 1776000480, hash = 'parity8';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500009, nick = 'Parity 9', status = 0, time = 1776000540, hash = 'parity9';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500010, nick = 'Parity 10', status = 1, time = 1776000600, hash = 'parity10';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500011, nick = 'Parity 11', status = 2, time = 1776000660, hash = 'parity11';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500012, nick = 'Parity 12', status = 0, time = 1776000720, hash = 'parity12';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500013, nick = 'Parity 13', status = 1, time = 1776000780, hash = 'parity13';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500014, nick = 'Parity 14', status = 2, time = 1776000840, hash = 'parity14';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500015, nick = 'Parity 15', status = 0, time = 1776000900, hash = 'parity15';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500016, nick = 'Parity 16', status = 1, time = 1776000960, hash = 'parity16';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500017, nick = 'Parity 17', status = 2, time = 1776001020, hash = 'parity17';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500018, nick = 'Parity 18', status = 0, time = 1776001080, hash = 'parity18';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500019, nick = 'Parity 19', status = 1, time = 1776001140, hash = 'parity19';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500020, nick = 'Parity 20', status = 2, time = 1776001200, hash = 'parity20';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500021, nick = 'Parity 21', status = 0, time = 1776001260, hash = 'parity21';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500022, nick = 'Parity 22', status = 1, time = 1776001320, hash = 'parity22';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500023, nick = 'Parity 23', status = 2, time = 1776001380, hash = 'parity23';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500024, nick = 'Parity 24', status = 0, time = 1776001440, hash = 'parity24';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500025, nick = 'Parity 25', status = 1, time = 1776001500, hash = 'parity25';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500026, nick = 'Parity 26', status = 2, time = 1776001560, hash = 'parity26';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500027, nick = 'Parity 27', status = 0, time = 1776001620, hash = 'parity27';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500028, nick = 'Parity 28', status = 1, time = 1776001680, hash = 'parity28';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500029, nick = 'Parity 29', status = 2, time = 1776001740, hash = 'parity29';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500030, nick = 'Parity 30', status = 0, time = 1776001800, hash = 'parity30';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500031, nick = 'Parity 31', status = 1, time = 1776001860, hash = 'parity31';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500032, nick = 'Parity 32', status = 2, time = 1776001920, hash = 'parity32';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500033, nick = 'Parity 33', status = 0, time = 1776001980, hash = 'parity33';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500034, nick = 'Parity 34', status = 1, time = 1776002040, hash = 'parity34';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500035, nick = 'Parity 35', status = 2, time = 1776002100, hash = 'parity35';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500036, nick = 'Parity 36', status = 0, time = 1776002160, hash = 'parity36';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500037, nick = 'Parity 37', status = 1, time = 1776002220, hash = 'parity37';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500038, nick = 'Parity 38', status = 2, time = 1776002280, hash = 'parity38';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500039, nick = 'Parity 39', status = 0, time = 1776002340, hash = 'parity39';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500040, nick = 'Parity 40', status = 1, time = 1776002400, hash = 'parity40';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500041, nick = 'Parity 41', status = 2, time = 1776002460, hash = 'parity41';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500042, nick = 'Parity 42', status = 0, time = 1776002520, hash = 'parity42';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500043, nick = 'Parity 43', status = 1, time = 1776002580, hash = 'parity43';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500044, nick = 'Parity 44', status = 2, time = 1776002640, hash = 'parity44';
INSERT INTO lh_chat SELECT * FROM parity_chat;
UPDATE parity_chat SET id = 500045, nick = 'Parity 45', status = 0, time = 1776002700, hash = 'parity45';
INSERT INTO lh_chat SELECT * FROM parity_chat;

INSERT INTO lh_abstract_saved_search (id,name,params,user_id,position,scope,days,updated_at,requested_at,total_records,passive,description,status,sharer_user_id) VALUES
(504,'All chats','{"filter":{},"input_form":{}}',1,0,'chat',0,UNIX_TIMESTAMP(),0,0,0,'Every chat',0,0),
(503,'Pending <b>chats</b>','{"filter":{"filter":{"lh_chat.status":0}},"input_form":{}}',1,0,'chat',0,UNIX_TIMESTAMP(),0,7,1,'Only "pending" ones',0,0),
(502,'Mails','{"filter":{},"input_form":{}}',1,0,'mail',0,UNIX_TIMESTAMP(),0,0,0,'',0,0),
(501,'Of an extension','{"filter":{},"input_form":{}}',1,0,'parity',0,UNIX_TIMESTAMP(),0,3,0,'',0,0),
(505,'Shared with me','{"filter":{},"input_form":{}}',1,0,'chat',0,UNIX_TIMESTAMP(),0,0,0,'',1,1);

-- Public forms: ng-* attributes with expressions, a plain one and a range without them
INSERT INTO lh_abstract_form (id,name,content,configuration,recipient,active,name_attr,intro_attr,xls_columns,pagelayout,post_content,form_type,agent_evaluation,alias) VALUES
(701,'Parity bindings','<h2 id="head">Order</h2>
<p>[[input||type=text||name=nick||ng-model=nick||value=||placeholder=Nick]]</p>
<p id="greeting">Hello {{nick}}!</p>
<p>[[combobox||name=kind||ng-model=kind||options=Choose#Private#Company||value=Choose]]</p>
<div id="company" ng-show="kind == ''Company''"><label><input type="checkbox" name="vat" ng-model="vat"> VAT payer</label></div>
<div id="private" ng-hide="kind == ''Company''">Private person</div>
<div id="code" ng-if="vat && kind == ''Company''"><input type="text" name="vat_code" placeholder="VAT code"></div>
<div ng-init="count = 2; price = 10"><input type="number" name="count" ng-model="count" min="1"> <span id="total">{{count * price}} EUR</span></div>
<p><label><input type="radio" name="size" value="s" ng-model="size"> S</label> <label><input type="radio" name="size" value="l" ng-model="size"> L</label> <span id="size" ng-class="{''text-danger'': size == ''l''}">{{size == ''l'' ? ''Large'' : ''Small''}}</span></p>
[[range||name=budget||min=0||max=500||StartValue=100||EndValue=300||usejquislider=true]]<div id="budgetSlider"></div>
<p id="budget">{{ngbudgetFrom}} - {{ngbudgetTill}}</p>
<p id="literal" ng-non-bindable>{{ 1 + 1 }}</p>
<button type="submit" name="SubmitForm" class="btn btn-primary" ng-disabled="!nick">Send</button>','','',1,'','','','','Collected {hash}',0,0,''),
(702,'Parity plain','<p>Plain form</p>
<p>[[input||type=text||name=nick||value=||required=required||name_literal=Nick]]</p>
<p>[[textarea||name=question||value=]]</p>','','',1,'','','','','Collected {hash}',0,0,''),
(703,'Parity range','[[range||name=age||min=18||max=99||StartValue=20||EndValue=40||usejquislider=false]]','','',1,'','','','','Collected {hash}',0,0,'');
