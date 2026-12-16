<?php

function HookConsentmanagerEditEndofmetadataaddcustomfield()
{
    global $consent_attach_upload, $lang, $locked_fields, 
           $multiple, $resource, $save_errors, $upload_review_mode;

    if ($consent_attach_upload == true && $multiple == false && $upload_review_mode == true) {

        if (!consentmanager_check_read()) {
            return false;
        }

        if (!isset($resource['resource_consent'])) {
            $resource['resource_consent'] = getval("resource_consent", 0, false, is_positive_int_loose(...));
        }

        $consents = consentmanager_get_linkable_consents_grouped();

        if (empty($consents)) {
            return false;
        }

        ?>
        <div class="Question <?php if($upload_review_mode && in_array("resource_consent", $locked_fields)){echo "lockedQuestion ";} if(isset($save_errors) && is_array($save_errors) && array_key_exists('resource_consent',$save_errors)) { echo 'FieldSaveError'; } ?>" id="resource_consent" <?php if ($multiple) {?>style="display:none;"<?php } ?>>
            <label for="resource_consent">
            <?php

            echo escape($lang["manageconsent"]);

            if ($upload_review_mode) {
                renderLockButton('resource_consent', $locked_fields);
            }

            ?>
            </label>      
            <select class="stdwidth" name="resource_consent" id="resource_consent">
                <option value="0"></option>
                <?php

                    $current_group = null;

                    foreach ($consents as $consent) {
                        if ($consent['consent_status'] !== $current_group) {

                            // Close previous optgroup if not the first
                            if ($current_group !== null) {
                                echo '</optgroup>';
                            }

                            // Start new optgroup
                            $current_group = $consent['consent_status'];
                            echo '<optgroup label="' . escape($lang["consent_status_" . $current_group]) . '">';
                        }

                        // Output the option
                        echo '<option value="' . (int) $consent['ref'] . '"';
                        echo (isset($resource['resource_consent']) && $resource['resource_consent'] == $consent['ref']) ? ' selected': '';
                        echo '>';
                        echo escape($consent['name'] . ' (ID: ' . (int) $consent['ref'] . ')');
                        echo '</option>';
                    }

                    // Close the last optgroup
                    if ($current_group !== null) {
                        echo '</optgroup>';
                    }
                ?>
            </select>
            <div class="clearerleft"> </div>
        </div>
    <?php
    }    
}

function HookConsentmanagerEditAftersaveresourcedata(int|array $ref): bool|array 
{
    global $consent_attach_upload, $multiple, $upload_review_mode;

    if ($consent_attach_upload == true && $multiple == false && $upload_review_mode == true) {

        if (!consentmanager_check_read()) {
            return false;
        }

        $val = getval("resource_consent", 0, false, is_positive_int_loose(...));
        if ($val !== 0) {
            // Attempt to add consent record
            $result = consentmanager_link_consent($val, $ref);

            if(!$result) {
                return ['Error adding consent record'];
            }
        }
    }

    return true;
}

/**
 * Copy locked consent display data and, outside a batch, its association.
 *
 * @param array $resource Target resource data.
 * @param array $locked_fields Locked upload-review fields.
 * @param int $last_edited Source resource reference.
 * @param bool $save Whether to persist the association.
 * @param array $batch_context Consent authority prepared for this upload batch.
 * @return bool|array Target resource data, or false when the link fails.
 */
function HookConsentmanagerEditCopy_locked_data_extra(
    array $resource,
    array $locked_fields,
    int $last_edited,
    bool $save = false,
    array $batch_context = []
): bool|array
{
    global $consent_attach_upload;

    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if(isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"])) {
        // @see hook() for an explanation about the hook_return_value global
        $resource = $GLOBALS["hook_return_value"];
    }

    if ($consent_attach_upload && in_array('resource_consent', $locked_fields)) {

        if ($save && isset($batch_context['consentmanager'])) {
            // The batch item hook inserts this link after locked resource data is saved.
            return $resource;
        }

        if (!consentmanager_check_read()) {
            return false;
        }

        // Get the consent ref of the record added to the last edited resource
        $last_edited_consent = consentmanager_get_consents($last_edited);

        if (!empty($last_edited_consent)) {
            $consent = (int) $last_edited_consent[0]['ref'];
            if ($save && !consentmanager_link_consent($consent, (int) $resource['ref'])) {
                return false;
            }
            $resource['resource_consent'] = $consent;
            return $resource;
        } else {
            return false;
        }
    } else {
        // Return original resource due to way hook is implemented ($last_hook_value_wins = true)
        return $resource;
    }
}

/**
 * Authorise and insert locked consent links once for an upload-review batch.
 *
 * @param int $last_edited Source resource reference.
 * @param array $locked_fields Locked upload-review fields.
 * @param int[] $targets Remaining resource references in the batch.
 * @return array Consent authority for the current upload-review request.
 */
function HookConsentmanagerEditCopy_locked_data_extra_batch(
    int $last_edited,
    array $locked_fields,
    array $targets
): array
{
    global $consent_attach_upload;

    if (!$consent_attach_upload || !in_array('resource_consent', $locked_fields) || $targets === []) {
        return [];
    }
    return consentmanager_prepare_locked_consent($last_edited);
}

/**
 * Insert one prepared consent link and report a field error if it is denied.
 *
 * @param array $resource Target resource data after locked resource fields were copied.
 * @param array $locked_fields Locked upload-review fields.
 * @param array $batch_context Consent authority for this request.
 * @return array Field errors for the current target resource.
 */
function HookConsentmanagerEditCopy_locked_data_extra_batch_item(
    array $resource,
    array $locked_fields,
    array $batch_context
): array
{
    global $consent_attach_upload, $lang;

    if (
        !$consent_attach_upload
        || !in_array('resource_consent', $locked_fields)
        || !isset($batch_context['consentmanager'])
    ) {
        return [];
    }

    $context = $batch_context['consentmanager'];
    if ($context['consent'] === 0 && $context['authorised']) {
        return [];
    }
    if (
        !$context['authorised']
        || !consentmanager_insert_locked_link((int) $context['consent'], $resource)
    ) {
        return ['resource_consent' => $lang['error-permissiondenied']];
    }
    return [];
}
