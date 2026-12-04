UPDATE {TABLE}
SET title = :title,
    body = :body,
    button_text = :button_text,
    link_type = :link_type,
    link_page_id = :link_page_id,
    link_url = :link_url,
    enabled = :enabled,
    sort_order = :sort_order,
    schedule_start = :schedule_start,
    schedule_end = :schedule_end
WHERE id = :id
