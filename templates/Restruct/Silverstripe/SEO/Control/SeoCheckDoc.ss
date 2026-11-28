<%-- The body of the "About this check" dialog, sent by SeoCheckController::doc() and set as the modal's body by
     the panel script. First what the check looks at and how to fix it, for editors, in their language; then the
     check's spec, for developers, folded away and only there for admins (Spec is empty for everyone else). About
     and HowToFix are plain strings, escaped here; Spec is the escaped output of DocMarkdown. --%>
<%-- A check without a spec (a project's check) has Developer instead of Spec: its class, registry key and
     config, plain strings escaped here, for admins only as well. MoreInfoURL is the check's own docsUrl(), only
     ever http(s) (CheckRunner::safeUrl()), escaped for the attribute; product owner's call, 2026-11-28 --%>
<div class="seo-checks-doc__editor">
    <% if $About %><p>$About</p><% end_if %>
    <% if $HowToFix %>
        <h3><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocHowToFix 'How to fix' %></h3>
        <p>$HowToFix</p>
    <% end_if %>
    <% if $MoreInfoURL %>
        <p class="seo-checks-doc__more"><a href="$MoreInfoURL.ATT" target="_blank" rel="noopener noreferrer"><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocMoreInfo 'More information' %></a></p>
    <% end_if %>
</div>
<% if $Spec %>
    <details class="seo-checks-doc__developer">
        <summary><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocDevelopers 'For developers' %></summary>
        $Spec
    </details>
<% end_if %>
<% if $Developer %>
    <details class="seo-checks-doc__developer">
        <summary><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocDevelopers 'For developers' %></summary>
        <% with $Developer %>
            <p><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocClass 'Class' %>: <code>$CheckClass</code></p>
            <p><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocRegistered 'Registered on CheckRunner as' %> <code>$Key</code></p>
            <% if $Settings.Count %>
                <h3><%t Restruct\\Silverstripe\\SEO\\Control\\SeoCheckController.DocConfig 'Config' %></h3>
                <ul>
                    <% loop $Settings %><li><code>$Name</code>: <code>$Value</code></li><% end_loop %>
                </ul>
            <% end_if %>
        <% end_with %>
    </details>
<% end_if %>
