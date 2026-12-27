/* global.js : Functions to support features available globally throughout ResourceSpace */
var modalalign=false;
var modalfit=false;
var CentralSpaceLoading=false;
var ajaxinprogress=false;

const currentPageUrlParams = new URLSearchParams(window.location.search);
const external_access_key = currentPageUrlParams.get('k');

// prevent all caching of ajax requests by stupid browsers like IE
jQuery.ajaxSetup({ cache: false });

// function to help determine exceptions
function basename(path) {
    return path.replace(/\\/g,'/').replace( /.*\//, '' );
}

// IE 8 does not support console.log unless developer dialog is open, so we need a failsafe here if we're going to use it for debugging
   var alertFallback = false;
   if (typeof console === "undefined" || typeof console.log === "undefined") {
     console = {};
     if (alertFallback) {
         console.log = function(msg) {
              alert(msg);
         };
     } else {
         console.log = function() {};
     }
   }

var isMouse=false;
var mouseCheck=false;
function is_touch_device()
    {
        if (!mouseCheck) {
            mouseCheck = true;
            document.addEventListener("pointermove", (event) => {
                isMouse = event.pointerType === "mouse";
            }, {once: true});
        }
        return ('ontouchstart' in window // works on most browsers
            || (navigator.maxTouchPoints > 0)
            || (navigator.msMaxTouchPoints > 0))
            && !(matchMedia('(pointer:fine)').matches) 
            && !(isMouse);
    }



function SetCookie(cookieName, cookieValue, nDays, options = {})
    {
    var today = new Date();
    var expire = new Date();

    if (nDays==null || nDays==0) nDays=1;
    expire.setTime(today.getTime() + 3600000*24*nDays);

    // Default cookie options
    const settings = Object.assign({
        path: baseurl_short,
        sameSite: "Strict"
    }, options);

    let path = `;path=${settings.path};SameSite=${settings.sameSite};`;

    // Expire first the old cookie which might not be on the desired path (path used to be set to empty string which made
    // certain cookies be set at /pages) causing issues further down the process (e.g collection bar "thumbs" cookie which
    // was causing a "Exceeding call stack" error)
    var expired_date = new Date();
    expired_date.setTime(today.getTime() + 3600000 * 24 * -1);
    if (window.location.protocol === "https:")
        {
        document.cookie = cookieName + "=" + encodeURI(cookieValue) + ";expires=" + expired_date.toGMTString()+";secure";
        }
    else
        {
        document.cookie = cookieName + "=" + encodeURI(cookieValue) + ";expires=" + expired_date.toGMTString();
        }

    // Set cookie
    if (window.location.protocol === "https:")
        {
        document.cookie = cookieName+"="+encodeURI(cookieValue)+";expires="+expire.toGMTString()+path+";secure";
        }
    else
        {
        document.cookie = cookieName+"="+encodeURI(cookieValue)+";expires="+expire.toGMTString()+path;
        }
    }

function getCookie(c_name)
{
    var i,x,y,ARRcookies=document.cookie.split("; ");
    for (i=0;i<ARRcookies.length;i++)
    {
        x=ARRcookies[i].slice(0,ARRcookies[i].indexOf("="));
        y=ARRcookies[i].slice(ARRcookies[i].indexOf("=")+1);
        x=x.replace(/^\s+|\s+$/g,"");
        if (x==c_name)
        {
            return decodeURI(y);
        }
    }
}



/* Keep a global array of timers */
var timers = new Array();
var loadingtimers = new Array();

function ClearTimers()
    {
    // Remove all existing page timers.
    for (var i = 0; i < timers.length; i++)
        {
        clearTimeout(timers[i]);
        }
    }

function ClearLoadingTimers()
    {
    // Remove all existing page timers.
    for (var i = 0; i < loadingtimers.length; i++)
        {
        clearTimeout(loadingtimers[i]);
        }
    }

/* Scroll to top if parameter set - used when changing pages */
function pageScrolltop(element)
    {
    jQuery(element).animate({scrollTop:0}, 'fast');
    }

/* AJAX loading of central space contents given a link */
function CentralSpaceLoad (anchor,scrolltop,modal,keep_fragment = true, container_id = 'modal')
    {
    // Resource links always use their own overlay, including links from legacy pages.
    if (container_id !== 'viewoverlay' && jQuery('#viewoverlay').length
        && new URL(typeof anchor === 'string' ? anchor : anchor.href, window.location.href).pathname.endsWith('/pages/view.php'))
        {
        return ViewOverlayLoad(anchor, scrolltop);
        }

    ajaxinprogress=true;
    var CentralSpace=jQuery('#CentralSpace');

    if (typeof modal=='undefined') {modal=false;}

    // Prohibit edit page in modal when already in centralspace because this combination does not work
    if (basename(window.location.href).substr(0,8)=="edit.php" && typeof anchor.href!='undefined' && basename(anchor.href).substr(0,8)=="edit.php")
        {
        modal = false;
        }

    // Keep the resource visible until a linked metadata search can replace it.
    const searchView = !modal && anchor?.origin === window.location.origin
        && anchor.pathname.endsWith('/pages/search.php')
        && anchor.closest('#viewoverlay .single-resource');
    if (!modal)
        {
        ModalClose();
        if (!searchView) { ViewOverlayClose(); }
        }
    else
        {
        // Targeting a modal. Set the target to be the modal, not CentralSpace.
        CentralSpace=jQuery('#' + container_id);
        }

    // Handle straight urls:
    if (typeof(anchor)!=='object'){
        var plainurl=anchor;
        var anchor = document.createElement('a');
        anchor.href=plainurl;
    }

    // Remove fragments when necessary
    if(anchor.href.includes('#') && keep_fragment == false)
        {
        anchor.href = anchor.href.substr(0, anchor.href.lastIndexOf('#'));
        }

    /* Open as standard link in new tab (no AJAX) if URL is external */
    if (anchor.hostname != "" && window.location.hostname != anchor.hostname)
        {
        var win=window.open(anchor.href,'_blank');win.focus();
        return false;
        }

    /* Handle link normally (no AJAX) if the CentralSpace element does not exist */
    if (!CentralSpace )
        {
        location.href=anchor.href;
        return false;
        }

    /* more exceptions, going to or from pages without header */
    var fromnoheader=false;
    var tonoheader=false;
    if (
            basename(window.location.href).substr(0,11)=="preview.php"
            ||
            basename(window.location.href).substr(0,9)=="index.php"
            ||
            basename(window.location.href).substr(0,16)=="team_plugins.php"
            ||
            basename(window.location.href).substr(0,19)=="search_advanced.php"
        ) {
            fromnoheader=true;
        }

    if (
            basename(anchor.href).substr(0,11)=="preview.php"
            ||
            basename(anchor.href).substr(0,9)=="index.php"
            ||
            basename(anchor.href).substr(0,19)=="search_advanced.php"
        ) {
            tonoheader=true;
        }

    if (typeof fromnoheaderadd!=='undefined' && !modal)
        {
        for (var i = 0; i < fromnoheaderadd.length; i++)
            {
            if (basename(window.location.href).substr(0,fromnoheaderadd[i].charindex)==fromnoheaderadd[i].page) fromnoheader=true;
            }
        }
    if (typeof tonoheaderadd!=='undefined' && !modal)
        {
        for (var i = 0; i < tonoheaderadd.length; i++)
            {
            if (basename(anchor.href).substr(0,tonoheaderadd[i].charindex)==tonoheaderadd[i].page) tonoheader=true;
            }
        }

    // XOR to allow these pages to ajax with themselves
    if((tonoheader || fromnoheader) && !(fromnoheader && tonoheader) && !modal)
        {
        location.href = anchor.href;

        CentralSpace.trigger('CentralSpaceLoadedNoHeader', [{url: anchor.href}]);

        return false;
        }

    var url = anchor.href;
    var pagename=basename(url);
    pagename=pagename.substr(0, pagename.lastIndexOf('.'));
    var pluginname=getPluginName(url);

    var end_url = url.substr(url.indexOf('#'));
    // Drop # at end of url if present
    if (end_url.substr(0,1) == "#") {
        url = url.substr(0,url.length - end_url.length);
    }

    // Attach ajax parameter
    if (url.indexOf("?")!=-1)
        {
        url += '&ajax=true';
        }
    else
        {
        url += '?ajax=true';
        }

    // Reinstate # at end of url if present
    if (end_url.substr(0,1) == "#") {
        url += end_url;
    }

    if (modal) {url+="&modal=true";}

    // Fade out the link temporarily while loading. Helps to give the user feedback that their click is having an effect.
    // if (!modal) {jQuery(anchor).fadeTo(0,0.6);}

    if (searchView) {
        searchView.setAttribute('aria-busy', 'true');
    } else {
        CentralSpaceShowProcessing();
    }

    // Only the latest request for this container may replace its content.
    var load_request = {};
    CentralSpace.data('load-request', load_request);
    const loadingModal = modal && container_id !== 'viewoverlay';
    if (loadingModal) {
        // Open before requesting the content, after ModalLoad has established the calling context.
        CentralSpace.toggleClass('modal-loading-full', !modalfit && !modalalign)
            .attr('aria-busy', 'true').html(jQuery('#modal-loading-template').html());
        if (basename(anchor.pathname) === 'view.php') {
            CentralSpace.find('.modal-loading-maximise').attr('href', anchor.href);
        } else {
            CentralSpace.find('.modal-loading-maximise').remove();
        }
        jQuery('#modal_overlay').stop(true, true).show();
        CentralSpace.stop(true, true).show();
        ModalCentre();
        CentralSpace.focus();
    }

    jQuery.ajax({
        url: url,
        dataType: 'html',
        complete: function (xhr, status)
        {
        if (CentralSpace.data('load-request') !== load_request) { return; }
        CentralSpace.removeData('load-request');
        if (searchView) { searchView.removeAttribute('aria-busy'); }
        if (loadingModal) { CentralSpace.removeClass('modal-loading-full').removeAttr('aria-busy'); }
        var response = xhr.responseText;
        if(xhr.status == 403)
            {
            CentralSpaceHideProcessing();
            if (loadingModal) { ModalClose(); }
            styledalert(errortext,xhr.responseText);
            }
        else if (xhr.status == 205)
            {
            console.debug("Full page reload required " + response);
            CentralSpaceHideProcessing();
            if (loadingModal) { ModalClose(); }
            window.location.href = anchor.href;
            }
        else if (status=="error")
            {
            CentralSpaceHideProcessing();
            if (searchView) {
                styledalert(errortext, errorpageload + xhr.status);
            } else {
                CentralSpace.html(errorpageload + xhr.status + " " + xhr.statusText + "<br/>" + response);
            }
            if (loadingModal) { ModalCentre(); }
            jQuery(anchor).fadeTo(0,1);
            }
        else
            {
            // Load completed
            if (searchView && searchView.isConnected) { ViewOverlayClose(); }
            CentralSpace.html(response);
            CentralSpaceHideProcessing();
            if (modal && container_id === 'viewoverlay')
                {
                CentralSpace.css('display', 'flex').focus();
                UpdateViewOverlayAddress(CentralSpace[0]);
                }
            else if (modal)
                {
                // Show the modal
                ModalCentre();
                jQuery('#modal').focus();
                }



            // Only allow reordering when search results are collections
            if(basename(anchor.href).substr(0, 10) == 'search.php')
                {
                var query_strings = get_query_strings(anchor.href);

                if(!is_empty(query_strings))
                    {
                    if(query_strings.hasOwnProperty('search') && query_strings.search.substring(0, 11) !== '!collection')
                        {
                        allow_reorder = false;
                        }
                    }

                CentralSpace.trigger('CentralSpaceSortable');
                }

            CentralSpace.trigger('CentralSpaceLoaded', [{url: url}]);

            // Update title in browser for accessibility
            updatePageTitle(pagename, pluginname);

            // Change the browser URL and save the CentralSpace HTML state in the browser's history record.
            if(typeof(top.history.pushState)=='function' && !modal)
                {
                top.history.pushState(document.title+'&&&'+CentralSpace.html(), applicationname, anchor.href);
                }
            }

            /* Scroll to top if parameter set - used when changing pages */
            if (scrolltop==true)
                {
                if (modal)
                    {
                    pageScrolltop(container_id === 'viewoverlay' ? '#viewoverlay' : scrolltopElementModal);
                    }
                else
                    {
                    pageScrolltop(scrolltopElementCentral);
                    }
                }

            // Add accessibility enhancement:
            CentralSpace.append('<!-- Use aria-live assertive for high priority changes in the content: -->');
            CentralSpace.append('<span role="status" aria-live="assertive" class="ui-helper-hidden-accessible"></span>');

            // Add global trash bin:
            CentralSpace.append(global_trash_html);
            CentralSpace.trigger('prepareDragDrop');
        }
    });

    jQuery('#UICenter').show(0);

    ajaxinprogress=false;
    return false;
    }


/* When back button is clicked, reload AJAX content stored in browser history record */
top.window.onpopstate = function(event)
    {

    if (event.state?.resourceView) {
        // Re-authorise the resource without discarding the results underneath it.
        ViewOverlayLoad(event.state.resourceView);
        return;
    }
    if (document.getElementById('viewoverlay')?.dataset.returnUrl === location.href) {
        ViewOverlayClose();
        return;
    }
    if (!event.state) {return true;} // No state

   page=window.history.state;
   mytitle=page.substr(0, page.indexOf('&&&'));
   if (mytitle.substr(-1,1)!="'" && mytitle.length!=0) {
   page=page.substr(mytitle.length+3);
   document.title=mytitle;

    // Calculate the name of the page the user is navigating to.
    pagename=basename(document.URL);
    pagename=pagename.substr(0, pagename.lastIndexOf('.'));

    if (pagename=="home" || pagename=="view" || pagename=="preview" || pagename=="search" || pagename=="collection_manage"){

        // Certain pages do not handle back navigation well as start-up scripts are not executed. Always reload in these cases.

        // The ultimate fix is for this all to be unnecessary due
        // to scripts initialising correctly, perhaps using an event or similar,
        // or for all initialisation to have already completed in the header.php load ~DH

        CentralSpaceShowProcessing();
        window.location.reload(true);
        return true;
    }
    ModalClose();
    ViewOverlayClose();
    jQuery('#CentralSpace').html(page);

    }
}


/* AJAX posting of a form, result are displayed in the CentralSpace area. */
function CentralSpacePost (form, scrolltop, modal, update_history, container_id)
    {
    update_history = (typeof update_history !== "undefined" ? update_history : true);
    ajaxinprogress=true;
    var url=form.action;
    let CentralSpaceCtID = typeof container_id !== "undefined" ? container_id : 'CentralSpace';
    var CentralSpace=jQuery('#' + CentralSpaceCtID);// for ajax targeting top div

    formdata = jQuery(form).serialize();
    if (typeof modal=='undefined') {modal=false;}
    if (!modal)
        {
        // If what we're loading isn't a modal, close any modal. Ensures the modal closes if a link on it is clicked.
        ModalClose();
        ViewOverlayClose();
        }
    else
        {
        // Targeting a modal. Set the target to be the modal, not CentralSpace.
        CentralSpace=jQuery('#modal');
        }

        var end_url = url.substr(url.indexOf('#'));
        // Drop # at end of url if present
        if (end_url.substr(0,1) == "#") {
            url = url.substr(0,url.length - end_url.length);
        }
    
        // Attach ajax parameter
        if (url.indexOf("?")!=-1)
            {
            url += '&ajax=true';
            }
        else
            {
            url += '?ajax=true';
            }
        url += '&posting=true';
        // Reinstate # at end of url if present
        if (end_url.substr(0,1) == "#") {
            url += end_url;
        }

    CentralSpaceShowProcessing();

    pagename=basename(url);
    pagename=pagename.substr(0, pagename.lastIndexOf('.'));
    pluginname=getPluginName(url);
    jQuery.post(url,formdata,function(data, textStatus, xhr)
        {
        // A stale asset version requires a full page load. Preserve the quick search and its filters
        // without replaying POST requests from forms that could modify data.
        if (xhr.status === 205 && !modal && form.id === 'simple_search_form'
            && form.action === new URL(baseurl_short + 'pages/search.php', location.href).href)
            {
            CentralSpaceHideProcessing();
            if (form.isConnected) { HTMLFormElement.prototype.submit.call(form); }
            return;
            }
        // Check for a redirect (use instead of HTTP redirect to avoid URL not updating)
        if(isJson(data))
            {
            jsonresponse = JSON.parse(data);
            if(typeof jsonresponse.redirecturl !== "undefined")
                {
                const redirectUrl = new URL(jsonresponse.redirecturl, window.location.href);
                const infoLink = document.querySelector('#viewoverlay .tabs-container .tab[id="info"]');
                if (modal && infoLink
                    && redirectUrl.pathname.endsWith('/pages/view.php')
                    && (redirectUrl.searchParams.get('tab') || 'info') === 'info'
                    && new URL(form.action, window.location.href).pathname.endsWith('/pages/edit.php')
                    && new URL(infoLink.href, window.location.href).searchParams.get('ref') === redirectUrl.searchParams.get('ref'))
                    {
                    CentralSpaceHideProcessing();
                    // ModalClosed refreshes the existing info panel through AJAX.
                    ModalClose();
                    return;
                    }
                CentralSpaceLoad(jsonresponse.redirecturl);
                }
            return;
            }
        CentralSpaceHideProcessing();
        CentralSpace.html(data);

        jQuery('#UICenter').show(0);

        // Add global trash bin:
        CentralSpace.append(global_trash_html);
        CentralSpace.trigger('prepareDragDrop');



        // Update title in browser for accessibility
        updatePageTitle(pagename, pluginname);

        // Change the browser URL and save the CentralSpace HTML state in the browser's history record.
        if(update_history && typeof(top.history.pushState)=='function' && !modal)
            {
            top.history.pushState(document.title+'&&&'+data, pagetitle, form.action);
            }

        /* Scroll to top if parameter set - used when changing pages */
        if (scrolltop==true && (typeof preventautoscroll == 'undefined' || !preventautoscroll)) {
                if (modal)
                    {
                    pageScrolltop(scrolltopElementModal);
                    }
                else
                    {
                    pageScrolltop(scrolltopElementCentral);
                    }
        }

        // Reset scroll prevention flag
        preventautoscroll = false;

        return false;
        })
    .fail(function(result,textStatus) {
        if (result.status>0)
            {
            CentralSpaceHideProcessing();
            if(result.status == 409)
                {
                // This is used for edit conflicts - show the response
                CentralSpace.append(result.responseText);
                }
            else if(result.status == 403)
                {
                styledalert(errortext,result.responseText);
                }
            else
                {
                CentralSpace.html(errorpageload + result.status + ' ' + result.statusText + '<br/>URL:  ' + url + '<br/>POST data: ' + jQuery(form).serialize());
                }
            }
        });
    ajaxinprogress=false;

    return false;
    }


/* AJAX loading of CollectionDiv contents given a link */
function CollectionDivLoad (anchor, scrolltop = false, pulse = false, postData = undefined)
    {
    // Handle straight urls:
    if (typeof(anchor)!=='object'){
        var plainurl=anchor;
        var anchor = document.createElement('a');
        anchor.href=plainurl;
    }

    /* Handle link normally if the CollectionDiv element does not exist */

    if (jQuery('#CollectionDiv').length==0 && top.collections!==undefined)
        {
        top.collections.location.href=anchor.href;
        return false;
        }

    /* Scroll to top if parameter set - used when changing pages */
    if (scrolltop==true) {pageScrolltop(scrolltopElementCollection);}

    var url = anchor.href;

    if (url.indexOf("?")!=-1)
        {
        url += '&ajax=true';
        }
    else
        {
        url += '?ajax=true';
        }

    if (pulse) {
        url += '&pulse=true';
    }

    // Load the collection bar and execute a callback after the load has completed
    jQuery('#CollectionDiv').load(url, postData, function (response, status, request)
        {
        jQuery("#CollectionDiv").trigger("CollectionDiv_loaded");

        if (request.state() === 'rejected') {
            const loading = jQuery(this).find('.collection-bar-loading');
            const message = loading.attr('data-load-error');
            if (loading.closest('.state-closed').length) {
                loading.find('.icon-loader-circle').removeClass('icon-loader-circle lucide--spin')
                    .addClass('icon-circle-alert');
                loading.find('.ui-helper-hidden-accessible').text(message);
            } else {
                loading.text(message);
            }
            return;
        }

        // For each resource in centralspace, assume its not in the collection, so show + icon and hide - icon
        jQuery('div.ResourcePanel a.addToCollection').removeClass('DisplayNone');
        jQuery('div.ResourcePanel a.removeFromCollection').addClass('DisplayNone');

        jQuery('.resource-card-add-remove.addToCollection').removeClass('DisplayNone');
        jQuery('.resource-card-add-remove.removeFromCollection').addClass('DisplayNone');

        jQuery('div.menu-item[data-action="add"]').removeClass('DisplayNone');
        jQuery('div.menu-item[data-action="remove"]').addClass("DisplayNone");

        // For each resource in the collection bar, set all matching items in central space to hide + icon and show - icon
        collection_resources.forEach(function(value) {
            var resource_in_centralspace=jQuery('#ResourceShell' + value + '.ResourcePanel');
            var resource_card = jQuery('#ResourceShell' + value + ".resource-card");
            if(resource_in_centralspace.length == 0)
                {
                resource_in_centralspace=jQuery('#CentralSpace [data-identifier="'+jQuery(this).attr('data-identifier')+'"]');
                }
            resource_in_centralspace.find('div.ResourcePanelIcons > a.addToCollection').addClass('DisplayNone');
            resource_in_centralspace.find('div.ResourcePanelIcons > a.removeFromCollection').removeClass('DisplayNone');

            resource_card.find('.resource-card-add-remove.addToCollection').addClass('DisplayNone');
            resource_card.find('.resource-card-add-remove.removeFromCollection').removeClass('DisplayNone');

            resource_card.find('div.menu-item[data-action="add"]').addClass('DisplayNone');
            resource_card.find('div.menu-item[data-action="remove"]').removeClass("DisplayNone");
            });

        });

    return false;
    }


function directDownload(url, element = undefined)
    {
    console.debug('directDownload(url = %o, element = %o)', url, element);
    let downloadFrame = document.getElementById('dlIFrm');
    if (!downloadFrame) {
        downloadFrame = document.createElement('iframe');
        downloadFrame.id = 'dlIFrm';
        downloadFrame.title = 'Download';
        downloadFrame.hidden = true;
        document.body.appendChild(downloadFrame);
    }

    if (element) {
        const button = jQuery(element);
        const originalHtml = button.html();
        button.attr('aria-busy', 'true');
        // Keep Files icons and the size menu's file details intact while downloading.
        if (!element.matches('.resource-content-button, .resource-content-download a, [data-download-size]')) {
            button.html('<i class="icon-loader-circle lucide--spin" style="font-size: 100%"></i>');
        }
        jQuery(downloadFrame).one('load', () => {
            button.html(originalHtml);
            button.removeAttr('aria-busy');
        });
    }
    downloadFrame.src = url;
    }

function relateresources(ref,related,action, ctx)
    {
    var add_param='1';
    if (action=="remove") { add_param='0';}

    var post_data = {
    'ref': ref,
    'related': related,
    'add': add_param
    };

    api("update_related_resource", post_data, function(response) {
    if(response!= false)
        {
        jQuery('#relatedresource' + related).remove();
        return true;
        }
    else
        {
        alert ("ERROR");
        return false;
        }
    }, ctx);
    }

/*
When an object of class "CollapsibleSectionHead" is clicked then next element is collapsed or expanded.
 */
function registerCollapsibleSections(use_cookies, callback, data)
    {
    // Default params
    use_cookies = (typeof use_cookies !== 'undefined') ? use_cookies : true;

    jQuery(document).ready(function()
        {
        jQuery('.CollapsibleSectionHead').click(function()
            {
            cur    = jQuery(this).next();
            cur_id = cur.attr("id");
            var cur_state = null;

            if (cur.is(':visible'))
                {
                if(use_cookies)
                    {
                    SetCookie(cur_id, 'collapsed');
                    }

                cur_state = "collapsed";
                jQuery(this).removeClass('expanded');
                jQuery(this).addClass('collapsed');
                }
            else
                {
                if(use_cookies)
                    {
                    SetCookie(cur_id, 'expanded');
                    }

                cur_state = "expanded";
                jQuery(this).addClass('expanded');
                jQuery(this).removeClass('collapsed');
                }

            cur.stop(); // Stop existing animation if any
            cur.slideToggle(400, function () {
                if (callback) callback(this);
            });

            jQuery("#" + cur_id).trigger("ToggleCollapsibleSection", [{section_id: cur_id, state: cur_state}]);

            return false;
            }).each(function()
                {
                cur_id = jQuery(this).next().attr("id");

                if ((use_cookies && getCookie(cur_id) == 'collapsed') || jQuery(this).hasClass('collapsed'))
                    {
                    jQuery(this).next().hide();
                    jQuery(this).addClass('collapsed');
                    }
                else
                    {
                    jQuery(this).addClass('expanded');
                    }
                });
        });
    }

function getQueryStrings()
{
    var assoc  = {};
    var decode = function(s) { return decodeURIComponent(s.replace(/\+/g, " ")); };
    var queryString = location.search.substring(1);
    var keyValues = queryString.split('&');

    for(var i in keyValues) {
        if (typeof keyValues[i].split == 'function'){

            var key = keyValues[i].split('=');
            if (key.length > 1) {
                assoc[decode(key[0])] = decode(key[1]);
            }
        }
    }

    return assoc;
}

// Take the current query string and attach it to a form action
// Useful when avoiding moving away from the page you are on
function passQueryStrings(params, formID)
{
    var form_action = '';
    var query_string = '';
    var qs = getQueryStrings();

    if (params.constructor !== Array) {
        return false;
    }

    // Pass only specified params to the query string
    for (var i = 0; i < params.length; i++) {
        if (qs.hasOwnProperty(params[i]) && query_string === '') {
            query_string = params[i] + '=' + qs[params[i]];
        } else if(qs.hasOwnProperty(params[i]) && query_string !== '') {
            query_string += '&' + params[i] + '=' + qs[params[i]];
        }
    }

    form_action = document.getElementById(formID).action + '?' + query_string;

    if (document.getElementById(formID).action !== form_action) {
        document.getElementById(formID).action = form_action;
    }

    return true;
}

// Use this function to confirm special searches
// e.g: is_special_search('!collection', 11)
function is_special_search(special_search, string_length)
{
    var query_strings = getQueryStrings();

    if (is_empty(query_strings)) {
        return false;
    }

    return query_strings.search.substring(0, string_length) === special_search;
}

// Check if object is empty or not
// Note: safer solution compared to using keys()
function is_empty(object)
{
    for(var property in object) {

        if(object.hasOwnProperty(property)) {
            return false;
        }

    }

    return true;
}

// Returns object with all query strings found
// Note: should be used when the location does not have the correct URL
function get_query_strings(url)
{
    if (url.trim() === '') {
        return {};
    }

    var query_strings = {};
    var url_split = url.split('?');

    if (url_split.length === 1) {
        return query_strings;
    }

    url_split = url_split[1];
    url_split = url_split.split('&');

    for (var i = 0; i < url_split.length; i++) {
        var var_value_pair = url_split[i].split('=');
        query_strings[var_value_pair[0]] = decodeURI(var_value_pair[1]);
    }

    return query_strings;
}

/** Load resource views independently so a modal can open above them. */
function ViewOverlayLoad(url, jump)
{
    if (!jQuery('#viewoverlay').length) return CentralSpaceLoad(url, jump);
    ModalClose();
    return CentralSpaceLoad(SetContext(url), jump, true, true, 'viewoverlay');
}

// Use the existing resource landing parameters so copied links and refreshes open the same result.
function ViewOverlayReturnUrl()
{
    if (history.state?.resourceReturn) return history.state.resourceReturn;
    const url = new URL(location.href);
    if (!url.searchParams.has('open_resource')) return url.href;
    const panel = ['open_resource', 'open_tab', 'open_share', 'open_comments',
        'open_content_page', 'open_alternative_ref', 'open_rights_create'];
    for (const name of [...url.searchParams.keys()]) {
        if (panel.includes(name) || name.startsWith('open_resource_')) url.searchParams.delete(name);
    }
    return url.href;
}

function UpdateViewOverlayAddress(overlay)
{
    const target = overlay.querySelector('[data-resource-view-url]')?.dataset.resourceViewUrl;
    if (!target || location.pathname.endsWith('/pages/view.php')) return;
    const view = new URL(target, location.href);
    const params = view.searchParams;
    const ref = params.get('ref');
    if (!ref) return;
    const current = new URL(location.href);
    const previous = current.searchParams.get('open_resource');
    const base = ViewOverlayReturnUrl();
    overlay.dataset.returnUrl = base;
    if (previous === ref) return;

    const url = new URL(base);
    url.searchParams.set('open_resource', ref);
    for (const [key, value] of params) {
        if (key !== 'ref') url.searchParams.set('open_resource_' + key, value);
    }
    const tab = overlay.querySelector('[data-resource-tab]')?.dataset.resourceTab;
    if (tab && tab !== 'info') {
        url.searchParams.set('open_tab', tab);
        params.set('tab', tab);
    }
    const state = {resourceReturn: base, resourceView: view.href};
    if (previous) {
        history.replaceState(history.state?.resourceReturn ? state : history.state, '', url);
    } else {
        history.pushState(state, '', url);
    }
}

function ViewOverlayClose(returnToResults = false)
{
    const overlay = document.getElementById('viewoverlay');
    if (returnToResults && history.state?.resourceReturn && overlay?.dataset.returnUrl) {
        history.back();
        return;
    }
    if (overlay?.contains(window.lightbox?.$triggerElement?.[0])) {
        lightbox.end();
    }
    if (overlay?.dataset.returnUrl) {
        if (new URL(location.href).searchParams.has('open_resource')) {
            history.replaceState(history.state?.resourceReturn ? null : history.state, '', overlay.dataset.returnUrl);
        }
        delete overlay.dataset.returnUrl;
    }
    jQuery('#viewoverlay').removeData('load-request').hide().empty();
    const page = document.querySelector('meta[name="pagename"]');
    const plugin = document.querySelector('meta[name="pluginname"]');
    if (page && plugin) updatePageTitle(page.content, plugin.content);
}

function ModalLoad(url,jump,fittosize,align)
    {
    // Load to a modal rather than CentralSpace. "url" can be an anchor object.

    // Keep existing resource links and plugin calls targeting the view overlay.
    if (new URL(typeof url === 'string' ? url : url.href, window.location.href).pathname.endsWith('/pages/view.php')) {
        return ViewOverlayLoad(url, jump);
    }

    // No modal? Don't launch a modal. Go to CentralSpaceLoad
    if (!jQuery('#modal').length) {return CentralSpaceLoad(url,jump);}

    // Prohibit edit page in modal when already in centralspace because this combination does not work
    if (basename(window.location.href).substr(0,8)=="edit.php" && typeof url.href!='undefined' && basename(url.href).substr(0,8)=="edit.php")
        {
        return CentralSpaceLoad(url,jump);
        }

    // Keep dialogs above an open resource view, including on smaller screens.
    if (jQuery(window).width() <= 1235 && !jQuery('#viewoverlay').is(':visible'))
        {
        return CentralSpaceLoad(url,jump);
        }

    jQuery('#modal').draggable({ handle: ".RecordHeader", opacity: 0.7 });

    // Set modalfit so that resizing does not change the size
    modalfit = false;
    if ((typeof fittosize != 'undefined') && fittosize) {
        modalfit = true;
    }

    // Set modalalign to store the alignment of the current modal (needs to be global so that resizing the window still correctly aligns the modal)
    modalalign = false;
    if (typeof align != 'undefined') {
        modalalign = align;
    }

    // To help with calling of a popup modal from full modal, can return to previous modal location
    if (typeof modalurl != 'undefined') {
        modalbackurl = modalurl;
    }

    url=SetContext(url);
    modalurl=url;

    return CentralSpaceLoad(url,jump,true);
    }

function ModalPost(form,jump,fittosize)
    // Post to a modal rather than CentralSpace. "url" can be an anchor object.
    {
    var url=form.action;
    jQuery('#modal_overlay').show();
    jQuery('#modal').show();
    jQuery('#modal').draggable({ handle: ".RecordHeader" });

     // Set modalfit so that resizing does not change the size
    modalfit=false;
    if ((typeof fittosize != 'undefined') && fittosize) {
        modalfit = true;
    }

    ModalCentre();

    if (typeof modalurl != 'undefined') {
        modalbackurl = modalurl;
    }

    modalurl=url;
    return CentralSpacePost(form,jump,true);
    }

function ModalCentre()
{
    // Centre the modal and overlay on the screen.
    // Called automatically when opened and also when the browser is resized, but can also be called manually.

    // If modalfit is not specified default to the full modal dimensions
    if (modalalign == 'right') {
        modalmaxheight = Math.max(jQuery(window).height() - 100);
        modalwidth = 550;
    } else if (modalalign == 'rightnarrow') {
        modalmaxheight = Math.max(jQuery(window).height() - 100);
        modalwidth = 440;
    } else if ((typeof modalfit != 'undefined') && modalfit) {
        modalmaxheight = 'auto';
        modalwidth = 'auto';
    } else {
        modalmaxheight = "calc(100vh - 100px)";
        modalwidth = Math.min(jQuery(window).width() - 100, 1235);
    }

    jQuery('#modal').css({
        maxHeight: modalmaxheight,
        width: modalwidth
    });

    // Support alignment of modal (e.g. for 'My Account')
    topmargin = 30;
    if (modalalign == 'right' || modalalign == 'rightnarrow') {
        left = Math.max(jQuery(window).width() - jQuery('#modal').outerWidth(), 0) - 20;
        topmargin = 70;
    } else {
        left = Math.max(jQuery(window).width() - jQuery('#modal').outerWidth(), 0) / 2;
    }

    jQuery('#modal').css({
        top: topmargin + jQuery(window).scrollTop(),
        left: left + jQuery(window).scrollLeft()
    });
    // Resize knowledge base iframe to correct size if present
    if (jQuery('#knowledge_base').length) {
        jQuery('#knowledge_base').css('height', modalmaxheight);
        jQuery('#modal').css('overflow', 'hidden');
    } else {
        // Keep the large modal's content width stable before and after content loads.
        jQuery('#modal').css({
            overflow: 'auto',
            overflowY: !modalfit && !modalalign ? 'scroll' : 'auto'
        });
    }
}

function ModalClose()
{
    if (jQuery('#modal').data('load-request')) { CentralSpaceHideProcessing(); }
    jQuery('#modal').removeData('load-request').removeClass('modal-loading-full').removeAttr('aria-busy');
    jQuery('#modal_overlay').stop(true, true).hide();
    jQuery('#modal').stop(true, true).hide();
    jQuery('#modal').html('');
    jQuery('.toastify:not(.toastify-keep-on-modal-close)').hide();

    // Trigger an event so we can detect when a modal is closed
    if (typeof modalurl != 'undefined') {
        jQuery('#CentralSpace').trigger('ModalClosed', [{url: modalurl}]);
        delete modalurl;
    }

    let pagename = document.querySelector('meta[name="pagename"]').getAttribute('content');
    let pluginname = document.querySelector('meta[name="pluginname"]').getAttribute('content');
    updatePageTitle(jQuery('#viewoverlay').is(':visible') ? 'view' : pagename, pluginname);
    if (jQuery('#viewoverlay').is(':visible')) jQuery('#viewoverlay').focus();
}

// For modals, set what context the modal was called from and insert if missing
function SetContext(url)
    {
    if(typeof url != 'string'){url = url.href;}
    var query_strings = get_query_strings(url);
    var context = query_strings.context;

    if(context==undefined){
        if(jQuery('#modal').is(":visible")){
            context='Modal';
        } else {
            context='Body';
        }
        if (url.indexOf("?")!=-1){
            url = url + '&context=' + context;
        } else {
            url = url + '?context=' + context;
        }


    }

    return url;
    }

function ReplaceUrlParameter(url, parameter, value){
    var parameterstring = new RegExp('\\b(' + parameter + '=).*?(&|$)')
    if(url.search(parameterstring)>=0){
        return url.replace(parameterstring,'$1' + value + '$2');
        }
    return url + (url.indexOf('?')>0 ? '&' : '?') + parameter + '=' + value;
    }

function nl2br(text) {
  return (text).replace(/([^>\r\n]?)(\r\n|\n\r|\r|\n)/g, '$1' + '<br />' + '$2');
}

// Check if given JSON can be parsed or not
function isJson(str) {
    try {
        JSON.parse(str);
    } catch (e) {
        return false;
    }
    return true;
}

// Display toast notification on screen
function toastNotification(type, text, {
    dismissible = false,
    plainText = false,
    keepOnModalClose = false,
    pauseOnHover = true
} = {}) {
    let displayTime = dismissible ? 5000 : 3000;
    let closeButton = dismissible;
    let icon = "check";

    if (type == "Download") {
        icon = "download";
    } else if (type == "Error") {
        displayTime = 10000;
        closeButton = true;
        icon = "triangle-alert";
    }

    Toastify({
        text: '<i class="icon-' + icon + '"></i>&nbsp;&nbsp;'
            + (plainText ? jQuery('<span>').text(text).html() : text),
        className: "toastify-" + type + (keepOnModalClose ? " toastify-keep-on-modal-close" : ""),
        close: closeButton,
        gravity: "bottom",
        position: "center",
        duration: displayTime,
        stopOnFocus: pauseOnHover,
        escapeMarkup: false,
        offset: {
            y: 10
        },
    }).showToast();
}

function styledalert(title,text,minwidth){
 if(typeof minwidth === 'undefined') {
        minwidth = 300;
    }
    jQuery("#modal_dialog").html(text);
    jQuery("#modal_dialog").dialog({
        title: title,
        resizable: false,
        minWidth: minwidth,
        classes: {'ui-dialog': 'ui-corner-all no-close'},
        modal: true,
        maxHeight:500,
        buttons: [{
            // Decode the text label (see header.php) because jquery.dialog internally will also use textContent (safe sink)
            text: new DOMParser().parseFromString(oktext, 'text/html').documentElement.textContent,
            click: function() {
            jQuery( this ).dialog( "close" );
            }
        }],
        create: function(event, ui)
            {
            if (title == '')
                {
                jQuery('.ui-dialog-title').html('<i class=\'icon-info\' ></i>');
                }
            }
        });

    jQuery("#modal_dialog").bind('clickoutside',function(){
        jQuery( this ).dialog( "close" );
    });

    }

// Restrict all defined numeric fields
jQuery(document).ready(function()
    {
    jQuery('.numericinput').keypress(function(e)
        {
        var key = e.which || e.keyCode;
        if (!(key >= 48 && key <= 57) && // Interval of values (0-9)
             (key !== 8))             // Backspace
            {
            e.preventDefault();
            return false;
            }
        })
    });

// Date controls and metadata keys can supply either a number or a numeric string.
function isNumericValue(value) {
    return (typeof value === 'number' || (typeof value === 'string' && value.trim() !== ''))
        && Number.isFinite(Number(value));
}

function isNumericValue(value) {
    return (typeof value === 'number' || (typeof value === 'string' && value.trim() !== ''))
        && Number.isFinite(Number(value));
}

function array_diff(array_1, array_2)
    {
    var a    = []
    var diff = [];

    for(var i = 0; i < array_1.length; i++)
        {
        a[array_1[i]] = true;
        }

    for(var i = 0; i < array_2.length; i++)
        {
        if(a[array_2[i]])
            {
            delete a[array_2[i]];
            }
        else
            {
            a[array_2[i]] = true;
            }
        }

    for(var k in a)
        {
        diff.push(k);
        }

    return diff;
    }

/**
 * Load unified dropdown actions
 *
* @param {string} pagename
* @param {string|object} id The ID of the element where the actions should be loaded. Can also be a jQuery object.
* @param {string} type The action type (@see ajax/load_actions.php)
* @param {int} ref The associated (type) ref (e.g for type "collection", the collection ref)
* @param {object} extra_data Any other extra data the associated type might need (e.g for type "search", the searchparams)
*
* @return {Promise} Returns a promise of whether the actions were loaded or not (true/false)
*/
function LoadActions(pagename,id,type,ref, extra_data)
    {
    console.debug('LoadActions(pagename = %o, id = %o, type = %o, ref = %o, extra_data = %o)', pagename, id, type, ref, extra_data);

    var actionspace = typeof id === "object" ? id : jQuery('#' + id);
    console.debug('[LoadActions] actionspace = %o', actionspace);

    if(actionspace.attr('data-actions-loaded') != 0)
        {
        return jQuery.when(false);
        }

    CentralSpaceShowProcessing();
    url = baseurl_short+"pages/ajax/load_actions.php";
    var data = {
        actiontype: type,
        ref: ref,
        page: pagename
    };
    var data_obj = Object.assign({}, data, extra_data);
    var request = jQuery.ajax({
        type:'GET',
        url: url,
        data: data_obj,
        async: false
    });

    return jQuery.when(request)
        .then(function(response, status, xhr)
            {
            console.debug('[LoadActions] xhr = %o', xhr);
            if(response.includes('pagename="login"'))
                {
                styledalert(errortext,errornotloggedin + ' <a href="' + baseurl_short + '" target="_new">' + login + '</a>');
                }
            else if(!response.includes('<option'))
                {
                console.error('[LoadActions] Unexpected response, no options');
                }
            else
                {
                console.debug('[LoadActions] actionspace.html(response)');
                actionspace.html(response);
                
                // If type is selection collection, set attribute to 1 to prevent further reloading (not needed as selection 
                // collection actions won't change unless selection is cleared which is handled in ajax_collections.js)
                if(type == "selection_collection") 
                    {
                    actionspace.attr('data-actions-loaded','1');
                    } 
                else 
                    {
                    actionspace.attr('data-actions-loaded','0');
                    }

                // The following hack is required for Chrome (tested in version 111). When rendering dropdowns in the
                // lower part of the screen that slide upwards, the new options fail to show until the dropdown is reopened.
                setTimeout(() => actionspace.css('height', 'auto'), 100);

                return true;
                }

            return false;
            })
        .always(() => CentralSpaceHideProcessing());
    }

/**
* Get extension of a file
*
*/
function getFilePathExtension(path)
    {
    var filename   = path.split('\\').pop().split('/').pop();

    return filename.substring(filename.lastIndexOf('.') + 1, filename.length) || filename;
    }

/*
*
* Toggles the locking of an edit field
*
*/
function toggleFieldLock(field)
{
    if (typeof lockedfields === 'undefined') {
        lockedfields = new Array();
    }

    if (lockedfields.indexOf(field.toString())!=-1) {
        jQuery('#lock_icon_' + field + '> i').removeClass('icon-lock');
        jQuery('#lock_icon_' + field + '> i').addClass('icon-lock-open');
        jQuery('#lock_icon_' + field).parent().closest('div').removeClass('lockedQuestion');
        lockedfields = jQuery.grep(lockedfields, function(value) {return value != field.toString();});
        SetCookie('lockedfields',lockedfields.map(String));
    } else {
        jQuery('#lock_icon_' + field + '> i').removeClass('icon-lock-open');
        jQuery('#lock_icon_' + field + '> i').addClass('icon-lock');
        jQuery('#lock_icon_' + field).parent().closest('div').addClass('lockedQuestion');
        // Remove checksum as this will break things
        jQuery('#field_' + field + '_checksum').val("");
        jQuery('#' + field + '_checksum').val("");
        lockedfields.push(field.toString());
        SetCookie('lockedfields', lockedfields);
    }

    if (lockedfields.length > 0) {
        jQuery(".save_auto_next").show();
    } else {
        jQuery(".save_auto_next").hide();
    }

    return true;
}

/*
*
* Toggles the edit_multi_checkbox question on edit page when in batch edit mode (ie. multiple == true)
*
*/
function batch_edit_toggle_edit_multi_checkbox_question(question_ref)
    {
    var question = document.getElementById('question_' + question_ref);
    var modeselect = document.getElementById('modeselect_' + question_ref);
    var findreplace = document.getElementById('findreplace_' + question_ref);
    var revert = document.getElementById('revert_' + question_ref);
    var remove = document.getElementById('remove_from_field_' + question_ref);

    // The copy_from_field is rendered with an id of the resource_type_field ref, not the question_ref (seq number) passed in here
    // The resource_type_field ref is however the last digits of the checkbox name attribute, so use that to get the copyfrom element
    var this_checkbox=document.getElementById('editthis_' + question_ref);
    var copyfrom = document.getElementById('copy_from_field_' + this_checkbox.name.substring(15));

    var displayexisting = document.getElementById('displayexisting_' + question_ref);

    if(jQuery("#editthis_" + question_ref).prop("checked"))
        {
        question.style.display = 'block';
        modeselect.style.display = 'block';
        if(displayexisting)
            {
            displayexisting.style.display = 'block';
            getCurrentFixedListFieldVals(question_ref);
            setActionPromptText(question_ref);
            }
        }
    else
        {
        question.style.display = 'none';
        modeselect.style.display = 'none';
        findreplace.style.display = 'none';
        // revert is not always present, but if it is then hide it
        if(revert)
            {
            revert.style.display = 'none';
            }
        // copyfrom is not always present, but if it is then hide it
        if(copyfrom)
            {
            copyfrom.style.display = 'none';
            }
        // remove is not always present, but if it is then hide it
        if(remove)
            {
            remove.style.display = 'none';
            }

        // Only present for fixed list fields.
        if(displayexisting)
            {
            displayexisting.style.display = 'none';
            jQuery('div .currentmultiquestion' + question_ref).hide();
            }

        document.getElementById('modeselectinput_' + question_ref).selectedIndex = 0;
        }
    }

/*
*
* Redirects to a target URL after a specified delay time expressed in milliseconds
*
*/
function redirectAfterDelay(targetUrl,delayTime)
    {
    setTimeout(function()
        {
        window.location.href = targetUrl;
        }, delayTime);
    }

function UICenterScrollBottom()
    {
    // Smoothly croll to the bottom of the central container. Useful to show content after expanding a section at the bottom of the page (e.g. the uploader)
    window.setTimeout('jQuery(\'#UICenter\').animate({scrollTop: document.getElementById(\'UICenter\').scrollHeight },"slow");',300);
    }



/**
* Detect the users' local time zone using the Internationalisation API
*
* @returns {string}
*/
function detect_local_timezone()
    {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
    }




/**
 *
 * @summary Escape characters in a string that may cause the string to be interpreted as HTML in the browser. If regex pattern parameter use this to escape characters, otherwise use default regex pattern provided.
 *
 * @param {string} string - string potentially containing characters to escape - required
 * @param {string} pattern - regex pattern containing HTML characters to escape - not required
 *
 * @var  {array} entityMap - array of HTML entities with their escaped versions
 * @var {string} default_pattern  - default regex pattern to use if no pattern passed
 *
 * @returns {string} escaped_string - string with characters escaped
 *
 * @see upload_plupload.php plupload.addFileFilter()
 *
 */

function escape_HTML(string, pattern)
    {

    var entityMap = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
        '/': '&#x2F;',
        '`': '&#x60;',
        '=': '&#x3D;'
        };

    var default_pattern = "[&<>\"'`=]";

    // if regex pattern is not passed as argument use default pattern
    pattern =  (pattern === undefined) ? default_pattern : pattern;

    pattern = new RegExp(pattern, "g");

    var escaped_string = string.replace(pattern, function (s)
        {
        return entityMap[s];
        });

    return escaped_string;
    }

/* Manage .TabBar clicks so the show/hide the correct .TabbedPanel within .TabBar */

function SelectMetaTab(resourceid,tabnum,modal)
{
    if (modal)
        {
        jQuery('#Modaltabswitch'+tabnum+'-'+resourceid).siblings().removeClass('TabSelected');
        jQuery('#Modaltabswitch'+tabnum+'-'+resourceid).addClass('TabSelected');
        jQuery('div.MetaTabIsModal-'+resourceid).hide();
        jQuery('#Modaltab'+tabnum+'-'+resourceid).show();
        }
    else
        {
        jQuery('#tabswitch'+tabnum+'-'+resourceid).siblings().removeClass('TabSelected');
        jQuery('#tabswitch'+tabnum+'-'+resourceid).addClass('TabSelected');
        jQuery('div.MetaTabIsNotModal-'+resourceid).hide();
        jQuery('#tab'+tabnum+'-'+resourceid).show();
        }
}

/**
 * Handle clicks on the .TabBar in the resource downloads area
 *
 * @param {string} tabName - name of the tab clicked
 * @param {boolean} modal - whether the resource is opened in a modal or not
 */
function selectDownloadTab(tabName, modal)
    {
    if (modal)
        {
        jQuery('#modal #RecordDownloadTabButtons .Tab').removeClass('TabSelected');
        jQuery('#modal #'+tabName+'Button').addClass('TabSelected');
        jQuery('#modal #RecordDownloadTabContainer .RecordDownloadSpace').hide();
        jQuery('#modal #'+tabName).show();
        }
    else
        {
        jQuery('#RecordDownloadTabButtons .Tab').removeClass('TabSelected');
        jQuery('#'+tabName+'Button').addClass('TabSelected');
        jQuery('#RecordDownloadTabContainer .RecordDownloadSpace').hide();
        jQuery('#'+tabName).show();
        }
    }

function unsetCookie(cookieName, cpath)
    {
    document.cookie = cookieName + '=; expires=Thu, 01 Jan 1970 00:00:01 GMT;path=' + cpath;
    }


/**
* Check if system upgrade is in progress. Reloads the page if it is to show user current status.
*
* @return void
*/
function check_upgrade_in_progress()
{
    jQuery.ajax({
        type: 'GET',
        url: baseurl + "/pages/ajax/message.php",
        data: {
            ajax: true,
            check_upgrade_in_progress: true
        },
        dataType: "json"
    }).done(function(response) {
        if (response.status != "success") {
            return;
        }

        if (response.data.upgrade_in_progress) {
            window.location.reload(true);
        }
    });
}

/**
* Add hidden input dynamically to help further requests maintain modals.
*
* @param   {string}     form                The form ID to which to append the hidden input
* @param   {boolean}    decision_factor     TRUE to add it, FALSE otherwise
*
* @return boolean
*/
function add_hidden_modal_input(form, decision_factor)
    {
    if(!decision_factor)
        {
        return false;
        }

    jQuery('<input type="hidden" name="modal" value="true">').appendTo("#" + form);

    return true;
    }

function api(name, params, callback, post_data_extra = {}, options = {})
    {
    query = {};
    query["function"] = name;
    for (var key in params) {
        query[key] = params[key];
        }
    console.debug("API Query",query);

    postobj = Object.assign({}, post_data_extra);
    postobj['query'] = jQuery.param(query);
    postobj['authmode'] = "native";

    const onStart = (options && typeof options.onStart === "function") ? options.onStart : null;
    const onEnd   = (options && typeof options.onEnd === "function")   ? options.onEnd   : null;
    const onError = (options && typeof options.onError === "function") ? options.onError : null;

    if (onStart) onStart();

    // Below is used to get access to responseURL
    var xhr = new XMLHttpRequest();
    jQuery.ajax({
        method: 'POST',
        url: baseurl_short + 'api/?',
        data: postobj,
        xhr: function() {
            return xhr;
            }
        })
        .done(function(data, textStatus, jqXHR )
            {
            response = jqXHR.responseText;
            if(response.includes('pagename="login"'))
                {
                styledalert(errortext,errornotloggedin + ' <a href="' + baseurl_short + '" target="_new">' + login + '</a>');
                return false;
                }
            if(isJson(response))
                {
                response = JSON.parse(response)
                }
            if(typeof callback === "function")
                {
                callback(response);
                }
            })
        .fail(function(jqXHR, textStatus, errorThrown)
            {
            let response = jqXHR.responseJSON?.data?.message ?? textStatus;
            console.error("API Error: %s - %s", errorThrown, response);
            if (onError) onError();
            })
        .always(function() {
            if (onEnd) onEnd();
        });
    }

/**
* Deselect the children and all associated descendents of a given node in a category tree
* Children which are themselves parents will be opened if necessary so that their descendents can be deselected
*
* @param   {jsTree}     theJstree    The category tree component
* @param   {number}     nodeId       The node to be processed
*
* @return void
*/
function deselect_children_of_jstree_node(theJstree, nodeId)
{
    // Node is open by the time we get here so that its children can also be deselected if necessary
    var children_of_this = theJstree.jstree('get_children_dom', nodeId);

    for (var i = 0; i < children_of_this.length; i++) {
        // Trigger deselection of each child if necessary
        if (theJstree.jstree('is_selected', children_of_this[i].id)) {
            theJstree.jstree('deselect_node', children_of_this[i].id);
        } else if (theJstree.jstree('is_parent', children_of_this[i].id)) {
            // Child is not selected; but continue to process the descendents to cater for tier gaps
            if (theJstree.jstree('is_closed', children_of_this[i].id)) {
                theJstree.jstree('open_node', children_of_this[i].id, function(e, data) {
                    deselect_children_of_jstree_node(theJstree, e.id);
                });
            } else {
                // Child is already open
                deselect_children_of_jstree_node(theJstree, children_of_this[i].id);
            }
        }
    }
}


var ProcessingTimersActive=false;
var ProcessingFirstTimer=0;
var ProcessingSecondTimer=0;
var ProcessingDisplayTimer=0;
var ProcessingAPITimer=0;
var ProcessingMessages;
var ProcessingCount=-1;

/** Show processing messages in the standard box, or in the caller's own status element. */
function CentralSpaceShowProcessing(delay = 2000, defaultmessage = '', statusTarget = null)
    {
    if (ProcessingTimersActive) { return; }

    if (b_progressmsgs && (external_access_key == null || external_access_key.length == 0)) {
        const status = jQuery(statusTarget ?? '#ProcessingStatus');
        ProcessingMessages=[];
        ProcessingDisplayTimer = setInterval(CentralSpace_ProcessingDisplayTimer, 350, status);
        ProcessingFirstTimer=setTimeout(CentralSpace_ProcessingAPITimer, 1000);
        ProcessingAPITimer = setInterval(CentralSpace_ProcessingAPITimer, 2000);
        status.html(DOMPurify.sanitize(defaultmessage));
    }

    if (statusTarget === null) {
        ProcessingSecondTimer=setTimeout(
            function (){jQuery('#ProcessingBox').fadeIn('fast');},
            delay
        );
    }

    ProcessingTimersActive=true;
    }

function CentralSpaceHideProcessing()
    {
    if (!ProcessingTimersActive) { return; }

    jQuery('#ProcessingBox').fadeOut('fast');
    clearInterval(ProcessingDisplayTimer); ProcessingDisplayTimer=0; 
    clearTimeout(ProcessingFirstTimer);    ProcessingFirstTimer=0; 
    clearInterval(ProcessingAPITimer);     ProcessingAPITimer=0; 
    clearTimeout(ProcessingSecondTimer);   ProcessingSecondTimer=0; 

    ProcessingTimersActive=false;
    }

function CentralSpace_ProcessingDisplayTimer(status = jQuery('#ProcessingStatus'))
    {
    console.debug("Display timer tick, messages:", ProcessingMessages);
    var NewMessage=ProcessingMessages.shift();
    if (NewMessage!==undefined)
        {
        status.html(DOMPurify.sanitize(NewMessage));
        }
    }

var ProcessingAPIRequestActive = false;
function CentralSpace_ProcessingAPITimer()
{
    if (ProcessingAPIRequestActive) {
        return;
    }

    ProcessingAPIRequestActive = true;

    api(
        'get_processing_message',
        null,
        function(response) {
            if (response != false && Array.isArray(response)) {
                ProcessingMessages = ProcessingMessages.concat(response);
                console.debug('ProcessingMessages = %o', ProcessingMessages);
            }
        },
        ProcessingCSRF,
        {
            onEnd: function() {
                ProcessingAPIRequestActive = false;
            }
        }
    );
}



/**
* Generate ResourceSpace URL with context aware params (from an elements' data set).
*
* @param   {HTML element}  el         The element from which we want to generate a URL for
* @param   {string}        path       URL path
* @param   {string}        data_key   The data set key to retrieve params from. Note: the data value is an object
*
* @return string
*/
function GenerateRsUrlFromElement(el, path, data_key)
    {
    params = jQuery(el).data(data_key);
    url = baseurl_short + path + '?' + new URLSearchParams(params).toString();
    console.debug('[GenerateRsUrlFromElement] url = %s', url);
    return url;
    }

/**
 * Get client's date and time in friendly format
 *
 * @return string
 *
 */
function rsGetLocalDatetime()
    {
    var dt = new Date();
    var logtime = dt.getFullYear() + "-" +dt.getMonth() + "-" + dt.getDate() + " " + dt.getHours() + ":" + dt.getMinutes() + ":" + dt.getSeconds();
    return logtime;
    }

/**
 * Log all ResourceSpace global client side variables
 */
function resourcespace_get_global_state() {
    // global variables that exist in chrome browser by default
    let stdChromeVars = [
        "parent",
        "opener",
        "top",
        "length",
        "frames",
        "closed",
        "location",
        "self",
        "window",
        "document",
        "name",
        "customElements",
        "history",
        "locationbar",
        "menubar",
        "personalbar",
        "scrollbars",
        "statusbar",
        "toolbar",
        "status",
        "frameElement",
        "navigator",
        "origin",
        "external",
        "screen",
        "innerWidth",
        "innerHeight",
        "scrollX",
        "pageXOffset",
        "scrollY",
        "pageYOffset",
        "visualViewport",
        "screenX",
        "screenY",
        "outerWidth",
        "outerHeight",
        "devicePixelRatio",
        "clientInformation",
        "screenLeft",
        "screenTop",
        "defaultStatus",
        "defaultstatus",
        "styleMedia",
        "onsearch",
        "isSecureContext",
        "onabort",
        "onblur",
        "oncancel",
        "oncanplay",
        "oncanplaythrough",
        "onchange",
        "onclick",
        "onclose",
        "oncontextmenu",
        "oncuechange",
        "ondblclick",
        "ondrag",
        "ondragend",
        "ondragenter",
        "ondragleave",
        "ondragover",
        "ondragstart",
        "ondrop",
        "ondurationchange",
        "onemptied",
        "onended",
        "onerror",
        "onfocus",
        "onformdata",
        "oninput",
        "oninvalid",
        "onkeydown",
        "onkeypress",
        "onkeyup",
        "onload",
        "onloadeddata",
        "onloadedmetadata",
        "onloadstart",
        "onmousedown",
        "onmouseenter",
        "onmouseleave",
        "onmousemove",
        "onmouseout",
        "onmouseover",
        "onmouseup",
        "onmousewheel",
        "onpause",
        "onplay",
        "onplaying",
        "onprogress",
        "onratechange",
        "onreset",
        "onresize",
        "onscroll",
        "onseeked",
        "onseeking",
        "onselect",
        "onstalled",
        "onsubmit",
        "onsuspend",
        "ontimeupdate",
        "ontoggle",
        "onvolumechange",
        "onwaiting",
        "onwebkitanimationend",
        "onwebkitanimationiteration",
        "onwebkitanimationstart",
        "onwebkittransitionend",
        "onwheel",
        "onauxclick",
        "ongotpointercapture",
        "onlostpointercapture",
        "onpointerdown",
        "onpointermove",
        "onpointerup",
        "onpointercancel",
        "onpointerover",
        "onpointerout",
        "onpointerenter",
        "onpointerleave",
        "onselectstart",
        "onselectionchange",
        "onanimationend",
        "onanimationiteration",
        "onanimationstart",
        "ontransitionend",
        "onafterprint",
        "onbeforeprint",
        "onbeforeunload",
        "onhashchange",
        "onlanguagechange",
        "onmessage",
        "onmessageerror",
        "onoffline",
        "ononline",
        "onpagehide",
        "onpageshow",
        "onpopstate",
        "onrejectionhandled",
        "onstorage",
        "onunhandledrejection",
        "onunload",
        "performance",
        "stop",
        "open",
        "alert",
        "confirm",
        "prompt",
        "print",
        "queueMicrotask",
        "requestAnimationFrame",
        "cancelAnimationFrame",
        "captureEvents",
        "releaseEvents",
        "requestIdleCallback",
        "cancelIdleCallback",
        "getComputedStyle",
        "matchMedia",
        "moveTo",
        "moveBy",
        "resizeTo",
        "resizeBy",
        "scroll",
        "scrollTo",
        "scrollBy",
        "getSelection",
        "find",
        "webkitRequestAnimationFrame",
        "webkitCancelAnimationFrame",
        "fetch",
        "btoa",
        "atob",
        "setTimeout",
        "clearTimeout",
        "setInterval",
        "clearInterval",
        "createImageBitmap",
        "close",
        "focus",
        "blur",
        "postMessage",
        "onappinstalled",
        "onbeforeinstallprompt",
        "crypto",
        "indexedDB",
        "webkitStorageInfo",
        "sessionStorage",
        "localStorage",
        "chrome",
        "applicationCache",
        "onpointerrawupdate",
        "trustedTypes",
        "speechSynthesis",
        "webkitRequestFileSystem",
        "webkitResolveLocalFileSystemURL",
        "openDatabase",
        "caches",
        "ondevicemotion",
        "ondeviceorientation",
        "ondeviceorientationabsolute"
    ];

    let T = Object.keys(window)
        .filter(prop => stdChromeVars.indexOf(prop) < 0)
        .filter(prop => typeof window[prop] !== 'function')
        .sort()
    ;

    for (let i in T) {
        let prop = T[i];
        console.debug('%s: %s = %o', prop, typeof window[prop], window[prop]);
    }
}

function enforceSharePassword(error_text)
{
    let passwordInput = document.getElementById('sharepassword');
    if (passwordInput.hasAttribute('required') && passwordInput.value === '') {
        alert(error_text);
        return false;
    }
return true;
}

/**
 * Determine if we have minimum date parts in order to allow calling AutoSave (on edit page - see edit_fields/4.php)
 * @param {String} fieldidentifier 
 * @returns {bool}
 */
function sufficientDateParts(fieldidentifier)
{
    year = jQuery('#' + fieldidentifier + "-y").val() ?? "";
    month = jQuery('#' + fieldidentifier + "-m").val() ?? "";
    day = jQuery('#' + fieldidentifier + "-d").val() ?? "";
    hour = jQuery('#' + fieldidentifier + '-h').val() ?? "";
    minute = jQuery('#' + fieldidentifier + '-i').val() ?? "";

    console.debug("Day: (#" + fieldidentifier + "-d) : " + day);
    console.debug("Month: (#" + fieldidentifier + "-m) : " + month);
    console.debug("Year: (#" + fieldidentifier + "-y) : " +  year);
    console.debug("Hour: (#" + fieldidentifier + "-h) : " +  hour);
    console.debug("Minute: (#" + fieldidentifier + "-i) : " +  minute);

    const required_validator = (
        year !== '' // Always need a year
        && (day === '' || month !== '') // If a day is set then must have month
        && (hour === '' || day !== '') // If an hour is set then must have day
        && (minute === '' || hour !== '') // If a minute is set then must have hour
    );
    const optional_validator = (
        [year, month, day, hour, minute].filter(e => e === '').length === 5
        || required_validator
    );
    const valid = jQuery(`label[for="${fieldidentifier}"] > sup`).text() === '*'
        ? required_validator
        : optional_validator;

    if (!valid) {
        console.debug("Insufficient date inputs selected for field " + fieldidentifier + ". Preventing autosave");
    }
    return valid;
}

function registerResourceSelectDeselectHandlers() {
    jQuery('#CentralSpace').on('resourcesaddedtocollection', function(response,resource_list) {
        resource_list.forEach(function (resource)
            {
                jQuery("#ResourceShell" + resource).addClass("Selected");
                jQuery("#check" + resource).prop('checked','checked');
            });

        UpdateSelColSearchFilterBar();
        CentralSpaceHideProcessing();
    });

    jQuery('#CentralSpace').on('resourcesremovedfromcollection', function(response,resource_list) {
        resource_list.forEach(function (resource)
            {
                jQuery("#ResourceShell" + resource).removeClass("Selected");
                jQuery("#check" + resource).prop('checked','');
            });

        CentralSpaceHideProcessing();
        UpdateSelColSearchFilterBar();
    });
}

// Set a cookie to store the user's prefers-color-scheme value
function setThemePreference() {
    const darkMode = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    SetCookie('css_color_scheme', darkMode, 1000);
}

// Dynamically update header image using Ajax 
function updateHeaderImage() {
    const isDarkMode = window.matchMedia('(prefers-color-scheme: dark)').matches ? "dark" : "light";
    const ajax_url = baseurl_short + 'pages/ajax/header_image.php?force_appearance=' + encodeURIComponent(isDarkMode);

    jQuery.ajax({
        type: "GET",
        url: ajax_url,
        success: function(data) {
            jQuery('#HeaderImg').attr("src", DOMPurify.sanitize(data, { SAFE_FOR_URL: true }));
        }
    });
}



// Hide/show function for hidden fields.
document.addEventListener('click', function(e) {
    if (e.target && e.target.classList.contains('show-hidden-btn')) {
        const hiddenItem = e.target.nextElementSibling;
        if (hiddenItem) {
            hiddenItem.style.display = 'inline';
            e.target.style.display = 'none';
        }
    }
});

/**
 * Dynamically update the page title using Ajax.
 *
 * @param {string} pagename - The name of the page.
 * @param {string} [pluginname=''] - The name of the plugin (optional).
 */
function updatePageTitle(pagename, pluginname = '') {
    const params = new URLSearchParams({
        page: pagename
    });

    if (typeof pluginname !== 'undefined') {
        params.append('plugin', pluginname);
    }
    const ajax_url = baseurl_short + 'pages/ajax/update_page_title.php?' + params.toString();

    jQuery.ajax({
        type: "GET",
        url: ajax_url,
        success: function(data) {
            document.title = data;
        }
    })
}

/**
 * Extracts the plugin or core feature name from a page URL.
 * @param {string} url - The URL to extract the plugin name from.
 * @returns {string} The extracted plugin name or an empty string if not found.
 */
function getPluginName(url) {
    const match = url.match(/\/(?:plugins|features)\/([^/]+)\//);
    return match ? match[1] : '';
}

/**
 * Record upload events and server results in the current uploader's read-only log.
 * @param {Object} uploader Uppy instance that owns the files.
 * @param {HTMLTextAreaElement} field Log for this instance.
 * @param {Object} messages Lifecycle labels returned by get_upload_log_messages().
 * @returns {Object} Writers for individual messages and processing responses.
 */
function CreateUploadLog(uploader, field, messages)
{
    const latest = field?.closest('details')?.querySelector('[data-upload-log-latest]');
    const write = (file, message) => {
        if (!field?.isConnected) return;
        const line = [new Date().toLocaleTimeString(), file?.name, message].filter(Boolean).join(' - ');
        const follow = field.scrollTop + field.clientHeight >= field.scrollHeight - 1;
        field.value += '\n' + line;
        if (follow) field.scrollTop = field.scrollHeight;
        if (latest) latest.textContent = line;
    };
    uploader.on('file-added', file => write(file, messages.selected));
    uploader.on('upload', (_uploadId, files) => files.forEach(file => write(file, messages.started)));
    uploader.on('upload-success', file => write(file, messages.processing));
    uploader.on('restriction-failed', (file, error) => write(file, error.message));
    return {
        write,
        result(file, response) {
            const outcome = [response.message, response.id].filter(Boolean).join(' ');
            if (response.status === true) {
                write(file, [messages.completed, outcome].filter(Boolean).join(' - '));
            } else {
                write(file, [outcome, response.error && '[' + response.error + ']'].filter(Boolean).join(' '));
            }
        }
    };
}

/**
 * Share staging names and local resume handling between the two Uppy uploaders.
 * @param {Function} getUploader Returns the Uppy instance after it is initialised.
 * @returns {Object} Callbacks for preparing, resuming and completing uploads.
 */
function CreateTusUploadHandlers(getUploader)
{
    const resumed = new Map();
    const createId = () => {
        // getRandomValues also works when the installation is served over HTTP.
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    };

    return {
        prepare(files) {
            const updated = {};
            for (const [id, file] of Object.entries(files)) {
                const uploadTempId = file.meta.uploadTempId ?? createId();
                const dot = file.name.lastIndexOf('.');
                const hasExtension = dot > 0 && dot < file.name.length - 1;
                const stem = hasExtension ? file.name.slice(0, dot) : file.name;
                const extension = hasExtension ? file.name.slice(dot) : '';
                const bytes = new TextEncoder().encode(stem);
                const encoded = btoa(Array.from(bytes, byte => String.fromCharCode(byte)).join(''));
                const name = (encoded.replace(/\//g, 'RS_FORWARD_SLASH') + extension).slice(-30);
                updated[id] = {...file, meta: {...file.meta, uploadTempId, name: uploadTempId + '-' + name}};
            }
            return updated;
        },
        async onBeforeRequest(request, file) {
            if (file?.meta?.uploadTempId) {
                request.setHeader('Upload-Key', file.meta.uploadTempId);
            }
            if (!file || file.isRemote || request.getMethod() !== 'HEAD') {
                return;
            }
            // Use the stored staging metadata when a reload resumes an older transfer.
            const uploadUrl = request.getURL();
            try {
                const uploader = getUploader().getPlugin('Tus').uploaders[file.id];
                const uploads = await uploader.findPreviousUploads();
                const metadata = uploads.find(upload => upload.uploadUrl === uploadUrl)?.metadata;
                if (metadata) {
                    resumed.set(file.id, {uploadUrl, uploadTempId: metadata.uploadTempId ?? '', key: metadata.key ?? ''});
                }
            } catch (error) {
                console.debug('Unable to read previous TUS upload metadata', error);
            }
        },
        completed(file, response) {
            const previous = resumed.get(file.id);
            resumed.delete(file.id);
            // A rejected resume can fall back to a new transfer with a different URL.
            if (previous && previous.uploadUrl === response?.uploadURL) {
                const {uploadTempId, key} = previous;
                return {...file, meta: {...file.meta, uploadTempId, key}};
            }
            return file;
        },
        forget(file) {
            if (file) resumed.delete(file.id);
        },
    };
}

const tile_graph_legend = {
    id: 'tile_graph_legend',

    afterUpdate(chart, args, options) {
        const legendContainer = jQuery('#' + options.containerID);
        if (!legendContainer) return;
        legendContainer.children().remove();
        const ul = jQuery('<ul>');

        const items = chart.options.plugins.legend.labels.generateLabels(chart);
        items.forEach(item => {
            const bullet = jQuery('<span>').addClass('tile-graph-legend-bullet');
            bullet.css({background: item.fillStyle});
            const text = jQuery('<span>').addClass('tile-graph-legend-label');
            text.text(item.text);

            ul.append(
                jQuery('<li>')
                    .append(bullet)
                    .append(text)
            );
        });

        legendContainer.append(ul);
    }
};

// Keep searches shareable and restorable without putting the form's CSRF token in the URL.
function searchSystemConfiguration(form) {
    const url = new URL(form.action);
    const filter = form.elements.filter.value.trim();
    if (filter) url.searchParams.set('filter', filter);
    if (form.elements.only_modified.checked) url.searchParams.set('only_modified', 'yes');
    return CentralSpaceLoad(url.href, true);
}

// Config controllers can be checkboxes or selects with 0/1 values.
function updateConfigDependants(controller, input) {
    const scope = controller.closest('[data-config-fields]');
    const dependants = Array.from(scope.querySelectorAll('[data-config-parent]'));
    const duration = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 180;
    controller.dataset.configValue = input.type === 'checkbox' ? String(Number(input.checked)) : input.value;

    function update(parent, visited) {
        if (visited.has(parent)) {
            return;
        }
        visited.add(parent);
        for (const field of dependants) {
            if (field.dataset.configParent !== parent.dataset.configName) {
                continue;
            }
            const visible = !parent.disabled && parent.dataset.configValue === field.dataset.parentValue;
            if (field.disabled === visible) {
                field.disabled = !visible;
                field.inert = !visible;
                jQuery(field).stop(true, true)[visible ? 'slideDown' : 'slideUp'](duration);
            }
            if (field.hasAttribute('data-config-name')) {
                update(field, visited);
            }
        }
    }
    update(controller, new Set());
}

function finishConfigParentSave(controller, input, success) {
    input.disabled = false;
    if (!success) {
        if (input.type === 'checkbox') {
            input.checked = controller.dataset.configValue === '1';
        } else {
            input.value = controller.dataset.configValue;
        }
    }
    updateConfigDependants(controller, input);
}

// Setup pages can use table controls associated with a form outside their DOM subtree.
// Keep requests in edit order and let the server check the last acknowledged configuration version.
const pluginSetupSaves = new WeakMap();
function savePluginSetup(form, source) {
    const status = form.querySelector('[data-plugin-setup-form]');
    if (!status || status.dataset.pluginSetupForm !== form.id) {
        return;
    }
    const state = pluginSetupSaves.get(form) || {request: null, pending: false};
    pluginSetupSaves.set(form, state);
    state.pending = true;
    form.dispatchEvent(new CustomEvent('PluginSetupAutosavePending', {bubbles: true}));
    const question = source?.closest('.Question');
    const indicator = status.parentElement;
    if (question && form.contains(question)) {
        const label = question.querySelector(':scope > label');
        if (label) {
            label.after(indicator);
        } else {
            question.prepend(indicator);
        }
    } else {
        form.append(indicator);
    }
    indicator.hidden = false;
    status.textContent = status.dataset.saving;
    if (!state.request) {
        state.request = sendPluginSetupChanges(form, status, state).then(saved => {
            state.request = null;
            if (saved) {
                pluginSetupSaves.delete(form);
            }
            return saved;
        });
    }
    return state.request;
}

async function sendPluginSetupChanges(form, status, state) {
    while (state.pending) {
        state.pending = false;
        if (!form.reportValidity()) {
            status.textContent = status.dataset.error;
            form.dispatchEvent(new CustomEvent('PluginSetupAutosaveError', {bubbles: true}));
            return false;
        }
        const fields = new FormData(form);
        // Uploads keep their own submit action. Editing another setting must not send a selected file.
        for (const control of form.elements) {
            if (control.type === 'file') {
                fields.delete(control.name);
            }
        }
        fields.set('save', '1');
        fields.set('plugin_setup_version', status.dataset.version);
        try {
            const body = new URLSearchParams(fields);
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                keepalive: body.toString().length < 60000
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success' || typeof result.data?.version !== 'string') {
                throw new Error(result.data?.message || status.dataset.error);
            }
            status.dataset.version = result.data.version;
            status.textContent = state.pending ? status.dataset.saving : (result.data.message || status.dataset.saved);
            form.dispatchEvent(new CustomEvent('PluginSetupAutosaveComplete', {bubbles: true, detail: fields}));
            if (state.pending) {
                form.dispatchEvent(new CustomEvent('PluginSetupAutosavePending', {bubbles: true}));
            }
        } catch (error) {
            status.textContent = error instanceof SyntaxError || error instanceof TypeError
                ? status.dataset.error : error.message;
            form.dispatchEvent(new CustomEvent('PluginSetupAutosaveError', {bubbles: true}));
            return false;
        }
    }
    return true;
}

// A later edit may still be waiting for the first save to return its new configuration version.
let pluginSetupNavigation = 0;
function waitForPluginSetupSaves(event, navigate) {
    const forms = Array.from(document.forms).filter(form => pluginSetupSaves.has(form));
    if (forms.length === 0) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const navigation = ++pluginSetupNavigation;
    const saves = forms.map(form => pluginSetupSaves.get(form).request || savePluginSetup(form));
    Promise.all(saves).then(results => {
        if (navigation !== pluginSetupNavigation) {
            return;
        }
        const failed = results.indexOf(false);
        if (failed === -1) {
            navigate();
        } else {
            forms[failed].querySelector('[data-plugin-setup-form]').scrollIntoView({block: 'nearest'});
        }
    });
}

document.addEventListener('click', event => {
    const link = event.target.closest?.('a[href], [data-plugin-setup-navigation]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
        || link.hasAttribute('download') || (link.target && link.target !== '_self')
        || link.getAttribute('href')?.startsWith('#') || link.hasAttribute('data-menu-trigger')) {
        return;
    }
    waitForPluginSetupSaves(event, () => link.click());
}, true);

document.addEventListener('submit', event => {
    const form = event.target;
    const submitter = event.submitter;
    const target = submitter?.formTarget || form.target;
    if ((target && target !== '_self')
        || (form.querySelector('[data-plugin-setup-form]')
            && (!submitter || submitter.hasAttribute('data-plugin-setup-default')))) {
        return;
    }
    waitForPluginSetupSaves(event, () => form.requestSubmit(submitter || undefined));
}, true);

document.addEventListener('change', event => {
    const field = event.target;
    if (field.form && field.matches('input:not([type="hidden"], [type="file"]), select, textarea')) {
        savePluginSetup(field.form, field);
    }
});

// Enter in a setting edits that setting, even if the first visible button is a custom action such as Delete.
document.addEventListener('keydown', event => {
    const field = event.target;
    if (event.key === 'Enter' && !event.isComposing && field instanceof HTMLInputElement
        && ['text', 'password', 'number', 'email', 'url', 'search'].includes(field.type)
        && field.form?.querySelector('[data-plugin-setup-form]')) {
        event.preventDefault();
        field.blur();
    }
});

document.addEventListener('submit', event => {
    if (event.target.querySelector('[data-plugin-setup-form]')
        && (!event.submitter || event.submitter.hasAttribute('data-plugin-setup-default'))) {
        event.preventDefault();
        savePluginSetup(event.target, document.activeElement);
    }
});

jQuery(document).on('change', '[data-config-name] select, [data-config-name] input', function() {
    const controller = this.closest('[data-config-name]');
    if (!this.disabled && this.name === controller.dataset.configName) {
        updateConfigDependants(controller, this);
    }
});
