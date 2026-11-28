<%-- The holder of the checks panel: the full width of its sub-tab, like a GridField or a LiteralField. Not the
     admin's form-group holder (cms-forms' FormField_holder), whose label column stays empty here and whose field
     column is capped in width: the sub-tab's title already names the panel (product owner's call, 2026-11-28).
     The class "field" and the holder id keep it a field of the form; a message and a description show as the
     admin shows them. --%>
<div id="$HolderID" class="field<% if $extraClass %> $extraClass<% end_if %>">
    $Field
    <% if $Message %><p class="alert $AlertType" role="alert" id="message-$ID">$Message</p><% end_if %>
    <% if $Description %><p class="form__field-description form-text" id="describes-$ID">$Description</p><% end_if %>
</div>
