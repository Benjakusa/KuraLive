-- Keep results inserts available beyond the partitions defined in schema.sql.
-- Apply this file before 2027-01-01 and rerun safely during maintenance.
CREATE TABLE IF NOT EXISTS results_default
    PARTITION OF results DEFAULT;

CREATE TABLE IF NOT EXISTS results_y2027_q1
    PARTITION OF results FOR VALUES FROM ('2027-01-01') TO ('2027-04-01');
CREATE TABLE IF NOT EXISTS results_y2027_q2
    PARTITION OF results FOR VALUES FROM ('2027-04-01') TO ('2027-07-01');
CREATE TABLE IF NOT EXISTS results_y2027_q3
    PARTITION OF results FOR VALUES FROM ('2027-07-01') TO ('2027-10-01');
CREATE TABLE IF NOT EXISTS results_y2027_q4
    PARTITION OF results FOR VALUES FROM ('2027-10-01') TO ('2028-01-01');

CREATE TABLE IF NOT EXISTS results_y2028_q1
    PARTITION OF results FOR VALUES FROM ('2028-01-01') TO ('2028-04-01');
CREATE TABLE IF NOT EXISTS results_y2028_q2
    PARTITION OF results FOR VALUES FROM ('2028-04-01') TO ('2028-07-01');
CREATE TABLE IF NOT EXISTS results_y2028_q3
    PARTITION OF results FOR VALUES FROM ('2028-07-01') TO ('2028-10-01');
CREATE TABLE IF NOT EXISTS results_y2028_q4
    PARTITION OF results FOR VALUES FROM ('2028-10-01') TO ('2029-01-01');

CREATE TABLE IF NOT EXISTS results_y2029_q1
    PARTITION OF results FOR VALUES FROM ('2029-01-01') TO ('2029-04-01');
CREATE TABLE IF NOT EXISTS results_y2029_q2
    PARTITION OF results FOR VALUES FROM ('2029-04-01') TO ('2029-07-01');
CREATE TABLE IF NOT EXISTS results_y2029_q3
    PARTITION OF results FOR VALUES FROM ('2029-07-01') TO ('2029-10-01');
CREATE TABLE IF NOT EXISTS results_y2029_q4
    PARTITION OF results FOR VALUES FROM ('2029-10-01') TO ('2030-01-01');

-- If rows ever land in results_default, move them before attaching the matching
-- quarterly partition: create a staging table with LIKE results INCLUDING ALL,
-- move the target date range there, create/attach the partition, then insert the
-- staged rows back into results. Do this in a controlled maintenance window.
