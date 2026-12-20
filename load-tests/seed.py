"""Seed disposable PostgreSQL with configurable election-night workload volume."""
import argparse
import os
from werkzeug.security import generate_password_hash
import psycopg

DSN = os.environ.get("DATABASE_URL_DIRECT") or os.environ.get("DATABASE_URL")
PASSWORD = os.environ.get("LOAD_PASSWORD", "LoadTestPass1!")


def scaled(value, scale, minimum=1):
    return max(minimum, int(value * scale))


def seed_vote_batches(conn, poll_ids, votes_n: int, batch_size: int) -> None:
    """Insert votes in committed, resumable batches for safe seed retries."""
    polls_n = len(poll_ids)
    with conn.cursor() as cur:
        cur.execute("SET synchronous_commit TO off")
        for first in range(1, votes_n + 1, batch_size):
            last = min(first + batch_size - 1, votes_n)
            cur.execute(
                """INSERT INTO poll_votes (poll_id,session_hash,answers,voter_status,location)
                   SELECT (%s::uuid[])[((i-1) %% %s)+1],
                          md5('load-vote-'||(((i-1) %% %s)+1)||'-'||(((i-1) / %s)+1)),
                          '{"q1":"yes"}'::jsonb,'unregistered','{"county":"Nairobi"}'::jsonb
                   FROM generate_series(%s,%s) AS i
                   ON CONFLICT (poll_id,session_hash) DO NOTHING""",
                (poll_ids, polls_n, polls_n, polls_n, first, last),
            )
            conn.commit()
            print(f"seeded poll_votes through {last}/{votes_n}", flush=True)


def seed_session_batches(conn, agent_ids, sessions_n: int, batch_size: int) -> None:
    agents_n = len(agent_ids)
    with conn.cursor() as cur:
        cur.execute("SET synchronous_commit TO off")
        for first in range(1, sessions_n + 1, batch_size):
            last = min(first + batch_size - 1, sessions_n)
            cur.execute(
                """INSERT INTO user_sessions (token,user_id,expires_at)
                   SELECT md5('load-session-'||i), (%s::uuid[])[((i-1) %% %s)+1], now()+interval '30 days'
                   FROM generate_series(%s,%s) AS i
                   ON CONFLICT (token) DO NOTHING""",
                (agent_ids, agents_n, first, last),
            )
            conn.commit()
            print(f"seeded user_sessions through {last}/{sessions_n}", flush=True)


def seed(scale: float) -> None:
    if not DSN:
        raise SystemExit("Set DATABASE_URL_DIRECT or DATABASE_URL to a disposable database")
    managers_n = scaled(200, scale)
    agents_n = scaled(50_000, scale)
    stations_n = scaled(100_000, scale)
    results_n = scaled(5_000_000, scale)
    polls_n = scaled(500, scale)
    votes_n = scaled(20_000_000, scale)
    sessions_n = scaled(1_000_000, scale)
    password_hash = generate_password_hash(PASSWORD)

    with psycopg.connect(DSN, autocommit=False) as conn:
        with conn.cursor() as cur:
            cur.execute("SET synchronous_commit TO off")
            cur.execute(
                """INSERT INTO users (email,password_hash,name,role,status,admin_secret,force_password_reset)
                   VALUES ('load-admin@example.test',%s,'Load Admin','admin','Active','load-admin-secret',false)
                   ON CONFLICT (email) DO NOTHING""",
                (password_hash,),
            )
            cur.execute(
                """INSERT INTO users (email,password_hash,name,role,status,force_password_reset)
                   SELECT 'load-manager-'||lpad(i::text,4,'0')||'@example.test',%s,
                          'Load Manager '||i,'manager','Active',false
                   FROM generate_series(1,%s) AS i
                   ON CONFLICT (email) DO NOTHING""",
                (password_hash, managers_n),
            )
            cur.execute(
                "SELECT id FROM users WHERE email LIKE 'load-manager-%@example.test' ORDER BY email"
            )
            manager_ids = [row[0] for row in cur.fetchall()]
            cur.execute(
                """INSERT INTO users (email,password_hash,name,role,status,manager_id,force_password_reset)
                   SELECT 'load-agent-'||lpad(i::text,6,'0')||'@example.test',%s,
                          'Load Agent '||i,'agent','Active',
                          (%s::uuid[])[((i-1) %% %s)+1],false
                   FROM generate_series(1,%s) AS i
                   ON CONFLICT (email) DO NOTHING""",
                (password_hash, manager_ids, managers_n, agents_n),
            )
            cur.execute(
                "SELECT id, manager_id FROM users WHERE email LIKE 'load-agent-%@example.test' ORDER BY email"
            )
            agent_rows = cur.fetchall()
            agent_ids = [row[0] for row in agent_rows]
            agent_manager_ids = [row[1] for row in agent_rows]
            cur.execute(
                """INSERT INTO stations (name,county,constituency,ward,code,registered_voters,agent_id,manager_id)
                   SELECT 'Load Station '||i,'Nairobi','Westlands','Parklands','LS-'||i,800,
                          (%s::uuid[])[((i-1) %% %s)+1], (%s::uuid[])[((i-1) %% %s)+1]
                   FROM generate_series(1,%s) AS i""",
                (agent_ids, agents_n, agent_manager_ids, agents_n, stations_n),
            )
            cur.execute("SELECT id FROM stations WHERE name LIKE 'Load Station %' ORDER BY name")
            station_ids = [row[0] for row in cur.fetchall()]
            cur.execute(
                """INSERT INTO polls (manager_id,title,description,questions,status,starts_at,ends_at,share_token,settings)
                   SELECT (%s::uuid[])[((i-1) %% %s)+1], 'Load Poll '||lpad(i::text,4,'0'),
                          'Synthetic load poll',
                          '[{"id":"q1","text":"Choose","type":"single_choice","options":[{"id":"yes","text":"Yes"},{"id":"no","text":"No"}]}]'::jsonb,
                          'active',now()-interval '1 day',now()+interval '7 days',
                          'load-poll-'||lpad(i::text,4,'0'),
                          '{"allow_unregistered":true,"require_location":false}'::jsonb
                   FROM generate_series(1,%s) AS i
                   ON CONFLICT (share_token) DO NOTHING""",
                (manager_ids, managers_n, polls_n),
            )
            cur.execute("SELECT id FROM polls WHERE share_token LIKE 'load-poll-%' ORDER BY share_token")
            poll_ids = [row[0] for row in cur.fetchall()]
            conn.commit()
            print(f"seeded principals: managers={len(manager_ids)} agents={len(agent_ids)} stations={len(station_ids)} polls={len(poll_ids)}")

            cur.execute(
                """INSERT INTO results (station_id,agent_id,manager_id,station_name,agent_name,results_data,stats)
                   SELECT (%s::uuid[])[((i-1) %% %s)+1], (%s::uuid[])[((i-1) %% %s)+1],
                          (%s::uuid[])[((i-1) %% %s)+1], 'Load Station '||(((i-1) %% %s)+1),
                          'Load Agent '||(((i-1) %% %s)+1),
                          '{"candidate_a":120,"candidate_b":80}'::jsonb,'{"registered":800}'::jsonb
                   FROM generate_series(1,%s) AS i""",
                (station_ids, stations_n, agent_ids, agents_n, agent_manager_ids, agents_n,
                 stations_n, agents_n, results_n),
            )
            conn.commit()
            print(f"seeded results={results_n}")

            seed_vote_batches(conn, poll_ids, votes_n, 250_000)

            cur.execute(
                """INSERT INTO user_sessions (token,user_id,expires_at)
                   SELECT md5('load-session-'||i), (%s::uuid[])[((i-1) %% %s)+1], now()+interval '30 days'
                   FROM generate_series(1,%s) AS i
                   ON CONFLICT (token) DO NOTHING""",
                (agent_ids, agents_n, sessions_n),
            )
            conn.commit()
            print(f"seeded user_sessions={sessions_n}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--scale", type=float, default=1.0, help="fraction of the specified target dataset")
    parser.add_argument("--votes-only", action="store_true", help="resume poll vote seeding on an existing full seed")
    parser.add_argument("--sessions-only", action="store_true", help="resume user session seeding on an existing full seed")
    parser.add_argument("--vote-batch-size", type=int, default=250_000)
    args = parser.parse_args()
    if args.scale <= 0 or args.scale > 1:
        parser.error("--scale must be greater than 0 and at most 1")
    if args.vote_batch_size <= 0:
        parser.error("--vote-batch-size must be greater than zero")
    if args.votes_only and args.sessions_only:
        parser.error("--votes-only and --sessions-only cannot be used together")
    if args.votes_only:
        if not DSN:
            parser.error("Set DATABASE_URL_DIRECT or DATABASE_URL to a disposable database")
        votes_n = scaled(20_000_000, args.scale)
        with psycopg.connect(DSN, autocommit=False) as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT id FROM polls WHERE share_token LIKE 'load-poll-%' ORDER BY share_token")
                poll_ids = [row[0] for row in cur.fetchall()]
            if not poll_ids:
                raise SystemExit("No seeded load polls were found")
            seed_vote_batches(conn, poll_ids, votes_n, args.vote_batch_size)
    elif args.sessions_only:
        if not DSN:
            parser.error("Set DATABASE_URL_DIRECT or DATABASE_URL to a disposable database")
        sessions_n = scaled(1_000_000, args.scale)
        with psycopg.connect(DSN, autocommit=False) as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT id FROM users WHERE email LIKE 'load-agent-%@example.test' ORDER BY email")
                agent_ids = [row[0] for row in cur.fetchall()]
            if not agent_ids:
                raise SystemExit("No seeded load agents were found")
            seed_session_batches(conn, agent_ids, sessions_n, args.vote_batch_size)
    else:
        seed(args.scale)
