<%-- One robots checkbox as an item of the admin's CheckboxSetField (a form-check, not a form group of its own),
     with its description under the label, inside the item --%>
<div id="$HolderID" class="form-check<% if $extraClass %> $extraClass<% end_if %>">
    <label class="form-label form-check-label">
        $Field
        $Title
    </label>
    <% if $Message %><p class="alert $AlertType" role="alert" id="message-$ID">$Message</p><% end_if %>
    <% if $Description %><p class="form__field-description form-text" id="describes-$ID">$Description</p><% end_if %>
</div>
