set +e
echo "before: $(wp db query "SELECT status,next_execute_at FROM wpo5_fsp_planners WHERE id=8" --skip-column-names)"
wp db query "UPDATE wpo5_fsp_planners SET status='active' WHERE id=8 AND title=\"Ma's House Collection Highlights\""
echo "after: $(wp db query "SELECT status,next_execute_at,selected_posts FROM wpo5_fsp_planners WHERE id=8" --skip-column-names)"
