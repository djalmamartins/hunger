<?php

namespace Source\Support;

use Source\Core\Connect;

final class Audit
{
    private const IGNORED_ENTITIES = [
        "system_audit_logs", "app_log", "auth_throttle_events"
    ];

    public static function record(string $action, string $entity, $entityId = null, ?array $before = null, ?array $after = null): void
    {
        if (in_array($entity, self::IGNORED_ENTITIES, true)) {
            return;
        }

        try {
            $pdo = Connect::getInstance();
            $userId = isset($_SESSION["authUser"]) ? (int)$_SESSION["authUser"] : null;
            $context = self::changes($before ?? [], $after ?? []);
            $severity = $action === "delete" ? "warning" : "info";
            $labels = ["create" => "criou", "update" => "alterou", "delete" => "excluiu"];
            $description = sprintf("%s o registro %s #%s", $labels[$action] ?? $action, $entity, $entityId ?: "novo");
            $url = preg_replace("~^/acesso/.*~", "/acesso", (string)parse_url($_SERVER["REQUEST_URI"] ?? "", PHP_URL_PATH)) ?: null;
            $agent = mb_substr((string)($_SERVER["HTTP_USER_AGENT"] ?? ""), 0, 255);
            $ip = filter_var($_SERVER["REMOTE_ADDR"] ?? null, FILTER_VALIDATE_IP) ?: null;

            // Ação da equipe Hunger no CMS: o escopo vem da requisição, não da sessão.
            $tenantId = \Source\Tenancy\TenantContext::tenantId() ?? $_SESSION["tenantId"] ?? null;
            $storeId = \Source\Tenancy\TenantContext::storeId() ?? $_SESSION["storeId"] ?? null;
            $stmt = $pdo->prepare("INSERT INTO system_audit_logs (tenant_id, store_id, users_id, action, entity, entity_id, description, context_json, severity, ip, user_agent, url) VALUES (:tenant, :store, :user, :action, :entity, :entity_id, :description, :context, :severity, :ip, :agent, :url)");
            $stmt->execute(["tenant" => $tenantId !== null ? (int)$tenantId : null, "store" => $storeId !== null ? (int)$storeId : null, "user" => $userId, "action" => $action, "entity" => mb_substr($entity, 0, 100), "entity_id" => $entityId, "description" => $description, "context" => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "severity" => $severity, "ip" => $ip, "agent" => $agent, "url" => mb_substr((string)$url, 0, 255)]);

            // A trilha de auditoria fica toda aqui (Console › Logs), mas não vira aviso no sininho:
            // "Alteração no sistema" a cada registro enchia o sino da equipe (ADR 0645).
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'audit', ['event_type' => 'audit_write_failed', 'action' => $action, 'entity' => $entity]);
            error_log("Audit error: " . $exception->getMessage());
        }
    }

    private static function changes(array $before, array $after): array
    {
        $changed = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            if (in_array($key, ["created_at", "updated_at"], true) || ($before[$key] ?? null) === ($after[$key] ?? null)) {
                continue;
            }
            $changed[$key] = ["before" => self::safeValue($key, $before[$key] ?? null), "after" => self::safeValue($key, $after[$key] ?? null)];
        }
        return ["changed_fields" => array_keys($changed), "changes" => $changed];
    }

    private static function safeValue(string $key, $value)
    {
        if (preg_match("~pass|password|token|csrf|secret|session|auth|document|email|phone|api.?key|credential|mail_user|pay_live|pay_test~i", $key)) {
            return "[REDACTED]";
        }
        if (is_scalar($value) || $value === null) {
            return mb_substr(preg_replace("~[\\r\\n\\t]+~", " ", strip_tags((string)$value)), 0, 500);
        }
        return "[COMPLEX_DATA]";
    }
}
