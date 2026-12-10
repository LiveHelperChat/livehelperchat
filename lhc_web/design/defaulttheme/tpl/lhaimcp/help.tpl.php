<div class="d-flex justify-content-between align-items-center mb-2" ng-non-bindable>
	<h1 class="attr-header mb-0">
		<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','AI Help');?>
		<span class="badge badge-warning align-middle ml-1" style="font-size: 0.45em;"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Beta');?></span>
	</h1>
	<div>
		<?php if ($ai_configured) : ?>
			<span class="badge badge-info mr-2"><?php echo htmlspecialchars($ai_provider_label . ' · ' . $ai_model)?></span>
		<?php endif; ?>
		<button type="button" class="btn btn-sm btn-outline-secondary" id="aimcp-help-reset"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','New conversation');?></button>
		<?php if ($can_configure_ai) : ?>
			<a class="btn btn-sm btn-outline-secondary" href="<?php echo erLhcoreClassDesign::baseurl('aimcp/key')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Settings');?></a>
		<?php endif; ?>
	</div>
</div>

<div class="alert alert-info py-2 px-3 small mb-2" ng-non-bindable>
	<strong><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Beta feature');?>:</strong>
	<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','AI Help is currently in beta. Always verify critical permission findings against the tool calls executed.');?>
</div>

<?php if (!$ai_configured) : ?>
<div class="alert alert-warning" ng-non-bindable>
	<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','AI Help is not configured or is disabled.');?>
	<?php if ($can_configure_ai) : ?>
		<a href="<?php echo erLhcoreClassDesign::baseurl('aimcp/key')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Configure OpenAI, OpenRouter, or Claude AI in MCP Setup');?></a>.
	<?php endif; ?>
</div>
<?php endif; ?>

<div class="mb-2" ng-non-bindable>
	<small class="text-muted mr-2"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Examples:');?></small>
	<button type="button" class="btn btn-xs btn-outline-secondary mb-1 aimcp-example-btn" data-prompt="Why can't user alice@example.com see or open chat 123?"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help',"Why can't user see/open chat?");?></button>
	<button type="button" class="btn btn-xs btn-outline-secondary mb-1 aimcp-example-btn" data-prompt="Why can't user alice@example.com see or open email 123?"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help',"Why can't user see/open email?");?></button>
	<button type="button" class="btn btn-xs btn-outline-secondary mb-1 aimcp-example-btn" data-prompt="Why was chat 123 not auto-assigned to alice@example.com?"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help',"Why wasn't chat auto-assigned?");?></button>
	<button type="button" class="btn btn-xs btn-outline-secondary mb-1 aimcp-example-btn" data-prompt="What permissions are required to open /site_admin/mailconv/conversations?"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Permissions for a URL');?></button>
</div>

<div class="card mb-3" ng-non-bindable>
	<div class="card-body" id="aimcp-help-messages" style="min-height: 360px; max-height: 60vh; overflow-y: auto; background: #fafbfc;">
		<div class="text-muted small" id="aimcp-help-empty">
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Ask a question about operator permissions, chat/email visibility, or auto-assignment. MCP tools are executed read-only inside Live Helper Chat and only numeric IDs/flags are sent to the AI provider.');?>
			(<?php echo count($mcp_tools)?> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','tools available');?>)
		</div>
	</div>
</div>

<form id="aimcp-help-form" autocomplete="off" ng-non-bindable>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>
	<div class="form-group mb-2">
		<textarea class="form-control" id="aimcp-help-input" rows="2" placeholder="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help',"Ask e.g. Why can't user john@example.com see or open email 456?");?>" <?php if (!$ai_configured) : ?>disabled="disabled"<?php endif; ?>></textarea>
	</div>
	<div>
		<button type="submit" class="btn btn-sm btn-primary" id="aimcp-help-send" <?php if (!$ai_configured) : ?>disabled="disabled"<?php endif; ?>>
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help','Ask');?>
		</button>
	</div>
</form>

<script>
(function () {
	var form = document.getElementById('aimcp-help-form');
	var input = document.getElementById('aimcp-help-input');
	var sendBtn = document.getElementById('aimcp-help-send');
	var resetBtn = document.getElementById('aimcp-help-reset');
	var messagesEl = document.getElementById('aimcp-help-messages');
	var emptyEl = document.getElementById('aimcp-help-empty');
	var history = [];
	var busy = false;

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatText(text) {
		var html = escapeHtml(text);
		html = html.replace(/`([^`]+)`/g, '<code>$1</code>');
		html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
		html = html.replace(/\n/g, '<br>');
		return html;
	}

	function appendMessage(role, content, meta) {
		if (emptyEl) {
			emptyEl.style.display = 'none';
		}

		var wrapper = document.createElement('div');
		wrapper.className = 'mb-3 ' + (role === 'user' ? 'text-right' : 'text-left');

		var bubble = document.createElement('div');
		bubble.className = 'd-inline-block p-2 px-3 rounded border text-left ' + (role === 'user' ? 'bg-primary text-white border-primary' : (role === 'error' ? 'bg-light text-danger border-danger' : 'bg-white'));
		bubble.style.maxWidth = '88%';
		bubble.style.wordBreak = 'break-word';
		bubble.innerHTML = formatText(content);

		wrapper.appendChild(bubble);

		if (meta && meta.tool_trace && meta.tool_trace.length > 0) {
			var details = document.createElement('details');
			details.className = 'mt-2 small text-muted';

			var summary = document.createElement('summary');
			summary.style.cursor = 'pointer';
			summary.textContent = 'Tool calls executed (' + meta.tool_trace.length + ')';
			details.appendChild(summary);

			meta.tool_trace.forEach(function (step) {
				var pre = document.createElement('pre');
				pre.className = 'bg-light border rounded p-2 mt-1 mb-1';
				pre.style.maxHeight = '220px';
				pre.style.overflow = 'auto';
				pre.style.fontSize = '11px';
				pre.textContent = step.name + '(' + JSON.stringify(step.arguments) + ') [' + step.duration_ms + ' ms]\n'
					+ JSON.stringify(step.result, null, 2);
				details.appendChild(pre);
			});

			bubble.appendChild(details);
		}

		messagesEl.appendChild(wrapper);
		messagesEl.scrollTop = messagesEl.scrollHeight;
		return wrapper;
	}

	document.querySelectorAll('.aimcp-example-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!input.disabled) {
				input.value = btn.getAttribute('data-prompt') || '';
				input.focus();
			}
		});
	});

	if (resetBtn) {
		resetBtn.addEventListener('click', function () {
			history = [];
			messagesEl.innerHTML = '';
			if (emptyEl) {
				emptyEl.style.display = 'block';
				messagesEl.appendChild(emptyEl);
			}
			input.focus();
		});
	}

	if (input) {
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey) {
				e.preventDefault();
				form.dispatchEvent(new Event('submit'));
			}
		});
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (busy || input.disabled) {
				return;
			}

			var question = input.value.trim();
			if (!question) {
				return;
			}

			var csrfInput = form.querySelector('input[name="csfr_token"]');
			var csrfToken = csrfInput ? csrfInput.value : '';

			history.push({ role: 'user', content: question });
			appendMessage('user', question);
			input.value = '';

			busy = true;
			sendBtn.disabled = true;
			var pendingEl = appendMessage('assistant', 'Checking MCP tools...');

			fetch('<?php echo erLhcoreClassDesign::baseurl('aimcp/ask')?>', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-CSRFToken': csrfToken
				},
				body: JSON.stringify({ messages: history })
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				pendingEl.remove();
				if (data && !data.error) {
					var answer = data.answer || '(No response)';
					history.push({ role: 'assistant', content: answer });
					appendMessage('assistant', answer, { tool_trace: data.tool_trace || [] });
				} else {
					history.pop();
					appendMessage('error', (data && data.message) ? data.message : 'Request failed.');
				}
			})
			.catch(function (err) {
				pendingEl.remove();
				history.pop();
				appendMessage('error', 'Request failed: ' + err.message);
			})
			.finally(function () {
				busy = false;
				sendBtn.disabled = false;
				input.focus();
			});
		});
	}
})();
</script>
