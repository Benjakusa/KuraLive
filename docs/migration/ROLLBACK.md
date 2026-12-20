# PHP migration rollback

These commands are templates. Set the production context and verify deployment
names before running them. Preserve PostgreSQL and Redis state during an
application rollback.

1. Stop shifting traffic and route affected paths to the Flask service through
   the ingress/path routing configuration.
2. If PHP has accepted writes, keep Flask and PHP paused for those write paths
   until operators verify that database constraints and queue consumers remain
   compatible. Do not replay queued work through both stacks at once.
3. For Kubernetes, restore the previous ingress routing and inspect rollout
   status:

   ```sh
   kubectl rollout status deployment/kuralive-php-api
   kubectl get pods,svc -l app=kuralive
   ```

4. For local Compose, select the Flask profile and stop PHP only after routing
   has moved:

   ```sh
   docker compose --profile flask up -d backend worker frontend
   docker compose --profile php stop php-api php-worker php-scheduler
   ```

5. Check Flask `/health`, inspect database errors and queue depth, and reconcile
   accepted votes, results, and payments before reopening writes.
6. Preserve the PHP deployment and logs for diagnosis. Do not drop numbered SQL
   migrations or remove columns/indexes during incident response.

The incident commander should record the trigger, route groups moved, start/end
times, user-visible errors, data reconciliation, and the decision to resume or
abort the migration.
