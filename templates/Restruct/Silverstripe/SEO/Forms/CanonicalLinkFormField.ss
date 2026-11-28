<%-- The canonical target as one field (CanonicalLinkFormField). The LinkFormField classes are the named link
     field's own: its script shows the page tree or the URL input for the chosen type. No title, file, anchor or
     shortcode inputs: the page has no column for them --%>
<% if $ModeReadonly %>
    <%-- Nothing to choose (a virtual page, read-only rules): the stored target only, without the script's
         classes, which would hide every input when there is no type dropdown to read --%>
    <div class="fieldgroup seo-canonical-link">
        <div class="fieldgroupField">
            $ActiveTarget.SmallFieldHolder
        </div>
    </div>
<% else %>
    <div class="fieldgroup LinkFormField seo-canonical-link">
        <div class="namedlink-row">
            <div class="fieldgroupField LinkFormFieldLinkmode<% if $HideLinkmode %> d-none<% end_if %>">
                $ModeTarget.SmallFieldHolder
            </div>
        </div>
        <div class="namedlink-row">
            <% if $OffersPage %>
                <div class="fieldgroupField LinkFormFieldPageID">
                    $PageTarget.SmallFieldHolder
                </div>
            <% end_if %>
            <% if $OffersURL %>
                <div class="fieldgroupField LinkFormFieldCustomURL">
                    $URLTarget.SmallFieldHolder
                </div>
            <% end_if %>
        </div>
    </div>
<% end_if %>
