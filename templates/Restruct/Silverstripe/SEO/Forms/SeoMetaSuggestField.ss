<%-- The AI suggestions under the meta description. The script (seo-checks.js) fills .seo-suggest__results with
     the suggestions as buttons, set as text (never markup); the messages come translated in data-msg-*. Disabled,
     with the reason, only for administrators when AI is off or has no key (SeoMetaSuggestField::forPage()). --%>
<div class="seo-suggest" data-suggest-url="$SuggestURL.ATT" data-seo-targets="$Targets.ATT"
     data-msg-loading="$MsgLoading.ATT" data-msg-failed="$MsgFailed.ATT" data-msg-titles="$MsgTitles.ATT"
     data-msg-descriptions="$MsgDescriptions.ATT" data-msg-pick="$MsgPick.ATT" data-msg-filled="$MsgFilled.ATT"
     data-msg-busy="$MsgBusy.ATT">
    <button type="button" class="btn btn-outline-secondary font-icon-lamp seo-suggest__button"<% if $DisabledReason %> disabled="disabled"<% end_if %>>$ButtonLabel</button>
    <% if $DisabledReason %>
        <p class="form__field-description form-text seo-suggest__reason">$DisabledReason</p>
    <% else %>
        <span class="seo-suggest__status" role="status" aria-live="polite"></span>
        <div class="seo-suggest__results"></div>
        <p class="form__field-description form-text seo-suggest__privacy">$PrivacyNote</p>
    <% end_if %>
</div>
