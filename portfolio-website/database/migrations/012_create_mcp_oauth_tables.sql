-- OAuth sign-in and audit trail for the MCP server. Additive and safe to apply repeatedly.
-- Codes and tokens are stored only as SHA-256 hashes. All times are UTC.
CREATE TABLE IF NOT EXISTS oauth_clients (
    client_id VARCHAR(64) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    redirect_uris LONGTEXT NOT NULL CHECK (JSON_VALID(redirect_uris)),
    created_at DATETIME NOT NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS oauth_codes (
    code_hash CHAR(64) PRIMARY KEY,
    client_id VARCHAR(191) NOT NULL,
    user_id INT NOT NULL,
    redirect_uri VARCHAR(255) NOT NULL,
    code_challenge VARCHAR(128) NOT NULL,
    resource VARCHAR(255) NOT NULL,
    scope VARCHAR(100) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per connection. Refreshing replaces both hashes in place.
CREATE TABLE IF NOT EXISTS oauth_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id VARCHAR(191) NOT NULL,
    client_name VARCHAR(100) NOT NULL,
    user_id INT NOT NULL,
    scope VARCHAR(100) NOT NULL,
    resource VARCHAR(255) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    refresh_hash CHAR(64) NOT NULL UNIQUE,
    previous_refresh_hash CHAR(64) NULL,
    access_expires_at DATETIME NOT NULL,
    refresh_expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    rotated_at DATETIME NULL,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    INDEX idx_oauth_previous_refresh (previous_refresh_hash),
    INDEX idx_oauth_code (code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Never holds message bodies, post content, search text or tokens.
CREATE TABLE IF NOT EXISTS mcp_audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    token_id INT NULL,
    tool VARCHAR(64) NOT NULL,
    outcome ENUM('ok','tool_error','denied') NOT NULL,
    record_ref VARCHAR(64) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_mcp_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
