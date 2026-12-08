<?php

function get_mapped_fields()
{
    $query = 'SELECT DISTINCT field_id AS value FROM assign_request_map;';

    return ps_array($query, array());
}

function get_mapped_user_by_field($id, $value)
{
    $query = "SELECT user_id AS value
                FROM assign_request_map
               WHERE field_id = ? AND field_value = ?";

    $parameters = array("i",$id, "s",$value);
    return ps_value($query, $parameters, 0);
}

/**
 * Read the saved values of a routing rule for the setup form's autosave version.
 *
 * @param int $id Routing rule ID.
 * @return array The current rule, or an empty array if it was removed.
 */
function autoassign_get_mapping(int $id): array
{
    $rows = ps_query(
        'SELECT id, user_id, user_group_id, field_id, field_value FROM assign_request_map WHERE id = ?',
        ['i', $id]
    );
    // Match the string values returned by the unparameterised listing query.
    return array_map('strval', $rows[0] ?? []);
}
