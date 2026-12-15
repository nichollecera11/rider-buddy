import type { LtoComplianceRecord } from "../types/lto";

export type LtoBadgeTone = "verified" | "pending" | "warning" | "danger" | "missing";

export interface LtoBadgeInfo {
  tone: LtoBadgeTone;
  label: string;
  shortLabel: string;
  icon:
    | "shield-checkmark"
    | "time-outline"
    | "warning"
    | "alert-circle"
    | "document-text-outline";
  daysLeft: number | null;
  needsAttention: boolean;
}

export function getDaysUntilExpiry(expiryDate?: string | null): number | null {
  if (!expiryDate) return null;

  const parsed = new Date(expiryDate);
  if (Number.isNaN(parsed.getTime())) return null;

  const today = new Date();
  today.setHours(0, 0, 0, 0);

  const target = new Date(
    parsed.getFullYear(),
    parsed.getMonth(),
    parsed.getDate(),
  );

  return Math.round(
    (target.getTime() - today.getTime()) / (1000 * 60 * 60 * 24),
  );
}

export function getLtoBadgeInfo(
  record?: LtoComplianceRecord | null,
): LtoBadgeInfo {
  if (!record) {
    return {
      tone: "missing",
      label: "No OR/CR Uploaded",
      shortLabel: "No OR/CR",
      icon: "document-text-outline",
      daysLeft: null,
      needsAttention: true,
    };
  }

  const daysLeft = getDaysUntilExpiry(record.registration_expiry);

  if (record.status === "rejected") {
    return {
      tone: "danger",
      label: "OR/CR Rejected — Resubmit",
      shortLabel: "OR/CR Rejected",
      icon: "alert-circle",
      daysLeft,
      needsAttention: true,
    };
  }

  if (daysLeft !== null && daysLeft < 0) {
    const overdueDays = Math.abs(daysLeft);
    return {
      tone: "danger",
      label: `LTO Expired (${overdueDays}d ago)`,
      shortLabel: `Expired ${overdueDays}d ago`,
      icon: "alert-circle",
      daysLeft,
      needsAttention: true,
    };
  }

  if (daysLeft !== null && daysLeft <= 30) {
    return {
      tone: "warning",
      label:
        daysLeft === 0
          ? "LTO Expires Today"
          : `LTO Renew in ${daysLeft}d`,
      shortLabel: daysLeft === 0 ? "Expires Today" : `Renew in ${daysLeft}d`,
      icon: "warning",
      daysLeft,
      needsAttention: true,
    };
  }

  if (record.status === "pending") {
    return {
      tone: "pending",
      label: "OR/CR Pending Review",
      shortLabel: "OR/CR Pending",
      icon: "time-outline",
      daysLeft,
      needsAttention: false,
    };
  }

  return {
    tone: "verified",
    label: "LTO Verified",
    shortLabel: "LTO Verified",
    icon: "shield-checkmark",
    daysLeft,
    needsAttention: false,
  };
}

export function getLtoTonePalette(
  tone: LtoBadgeTone,
  surface: "dark" | "light",
): { bg: string; border: string; text: string } {
  if (surface === "dark") {
    switch (tone) {
      case "verified":
        return {
          bg: "rgba(32, 165, 115, 0.22)",
          border: "rgba(32, 165, 115, 0.45)",
          text: "#6EE7B7",
        };
      case "pending":
        return {
          bg: "rgba(255, 215, 0, 0.16)",
          border: "rgba(255, 215, 0, 0.38)",
          text: "#FDE047",
        };
      case "warning":
        return {
          bg: "rgba(245, 158, 11, 0.22)",
          border: "rgba(245, 158, 11, 0.5)",
          text: "#FCD34D",
        };
      case "danger":
        return {
          bg: "rgba(239, 68, 68, 0.24)",
          border: "rgba(239, 68, 68, 0.55)",
          text: "#FCA5A5",
        };
      default:
        return {
          bg: "rgba(255, 255, 255, 0.10)",
          border: "rgba(255, 255, 255, 0.22)",
          text: "#DDD6E4",
        };
    }
  }

  switch (tone) {
    case "verified":
      return {
        bg: "rgba(32, 165, 115, 0.12)",
        border: "rgba(32, 165, 115, 0.28)",
        text: "#15803D",
      };
    case "pending":
      return {
        bg: "rgba(245, 158, 11, 0.12)",
        border: "rgba(245, 158, 11, 0.3)",
        text: "#B45309",
      };
    case "warning":
      return {
        bg: "rgba(234, 88, 12, 0.12)",
        border: "rgba(234, 88, 12, 0.3)",
        text: "#C2410C",
      };
    case "danger":
      return {
        bg: "rgba(220, 38, 38, 0.11)",
        border: "rgba(220, 38, 38, 0.28)",
        text: "#B91C1C",
      };
    default:
      return {
        bg: "#F3F1F6",
        border: "#E2DDE8",
        text: "#6B6475",
      };
  }
}