<%-- The robots checkboxes' group (a CompositeField): the admin's CheckboxSetField markup, an optionset wrapper
     the admin aligns with the group's label and spaces as a tight list --%>
<div class="optionset checkboxset">
    <% loop $FieldList %>
        $FieldHolder
    <% end_loop %>
</div>
