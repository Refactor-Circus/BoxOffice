import { UBadge as e } from "@refactor-circus/atrium/ui";
import { createBlock as t, defineComponent as n, openBlock as r, unref as i } from "vue";
import { AtriumIntegrationError as a, useAtriumIntegration as o } from "@refactor-circus/atrium";
import { useI18n as s } from "vue-i18n";
// src/components/boxOffice.ts
var c = [
	"requires_payment_method",
	"requires_action",
	"processing",
	"requires_capture",
	"succeeded",
	"canceled",
	"failed",
	"unknown"
], l = [
	"pending",
	"processed",
	"ignored",
	"mismatch",
	"unmatched",
	"failed",
	"unsupported",
	"requires_reconciliation"
], u = [
	"payment",
	"capture",
	"cancel",
	"refund",
	"dispute",
	"token",
	"other"
], d = [
	"pending",
	"sending",
	"delivered",
	"unknown",
	"failed"
], f = [
	"previewed",
	"refused",
	"applied",
	"not_applied"
], p = [
	"duplicate",
	"fraudulent",
	"requested_by_customer",
	"other"
], m = [
	"failed",
	"unmatched",
	"mismatch"
];
function h() {
	return o("box-office").client;
}
function g(e) {
	return `/box-office/payments/${encodeURIComponent(e)}`;
}
function _(e) {
	if (!e.response.ok) throw new a(e.response.status, e.error);
	return e.data;
}
function v(e) {
	return e;
}
function y(e) {
	try {
		return new Intl.NumberFormat("en", {
			style: "currency",
			currency: e
		}).resolvedOptions().maximumFractionDigits ?? 2;
	} catch {
		return 2;
	}
}
function b(e, t) {
	if (!e) return "";
	let n = y(e.currency);
	try {
		return new Intl.NumberFormat(t, {
			style: "currency",
			currency: e.currency
		}).format(e.value / 10 ** n);
	} catch {
		return `${(e.value / 10 ** n).toFixed(n)} ${e.currency}`;
	}
}
function x(e) {
	let t = y(e.currency);
	return (e.value / 10 ** t).toFixed(t);
}
function S(e, t) {
	let n = y(t), r = /^(\d+)(?:\.(\d*))?$/.exec(e.trim());
	if (!r || (r[2] ?? "").length > n) return null;
	let i = Number(r[1]) * 10 ** n + Number((r[2] ?? "").padEnd(n, "0") || "0");
	return Number.isSafeInteger(i) && i > 0 ? i : null;
}
function C(e, t) {
	return e ? new Intl.DateTimeFormat(t, {
		dateStyle: "medium",
		timeStyle: "short"
	}).format(new Date(e)) : "";
}
var w = {
	payment: {
		requires_payment_method: "neutral",
		requires_action: "warning",
		processing: "info",
		requires_capture: "warning",
		succeeded: "success",
		canceled: "neutral",
		failed: "error",
		unknown: "warning"
	},
	capture: {
		pending: "info",
		succeeded: "success",
		failed: "error",
		unknown: "warning"
	},
	refund: {
		pending: "info",
		succeeded: "success",
		failed: "error",
		canceled: "neutral",
		unknown: "warning"
	},
	dispute: {
		needs_response: "error",
		under_review: "warning",
		won: "success",
		lost: "error",
		accepted: "neutral"
	},
	event: {
		pending: "info",
		processed: "success",
		ignored: "neutral",
		mismatch: "warning",
		unmatched: "warning",
		failed: "error",
		unsupported: "neutral",
		requires_reconciliation: "warning"
	},
	follow_up: {
		pending: "info",
		sending: "info",
		delivered: "success",
		unknown: "warning",
		failed: "error"
	},
	recovery: {
		previewed: "info",
		refused: "warning",
		applied: "success",
		not_applied: "neutral"
	},
	method: {
		active: "success",
		disabled: "neutral"
	}
};
function T(e, t) {
	return t === null ? "neutral" : w[e][t] ?? "neutral";
}
function E(e, t) {
	return `box-office.status.${e}.${t ?? "none"}`;
}
function D(e) {
	return e.status === "requires_payment_method" || e.status === "requires_action" || e.status === "requires_capture" && e.amount_captured.value === 0;
}
function O(e) {
	return {
		value: Math.max(0, e.amount_captured.value - e.amount_refunded.value),
		currency: e.amount_captured.currency
	};
}
function k() {
	return globalThis.crypto.randomUUID();
}
function A(e) {
	let t = typeof e == "object" && e ? e : {}, n = typeof t.type == "string" ? t.type : null, r = typeof t.code == "string" ? t.code : n?.split(":").at(-1) ?? null, i = (e) => typeof e == "string" && e !== "" ? e : null, a = typeof t.errors == "object" && t.errors !== null ? t.errors : {}, o = typeof t.approval == "object" && t.approval !== null ? t.approval : null;
	return {
		code: r,
		title: i(t.title),
		detail: i(t.detail) ?? i(t.message),
		errors: a,
		approval: o
	};
}
var j = [
	"approval_invalid",
	"approval_expired",
	"approval_rate_limited",
	"approval_unavailable"
];
function M(e, t) {
	return e[t]?.[0] || Object.entries(e).find(([e]) => e.startsWith(`${t}.`))?.[1]?.[0];
}
// src/components/BoxOfficeStatusBadge.vue
var N = /* @__PURE__ */ n({
	__name: "BoxOfficeStatusBadge",
	props: {
		kind: {},
		status: {}
	},
	setup(n) {
		let a = n, { t: o } = s();
		return (n, s) => {
			let c = e;
			return r(), t(c, {
				color: i(T)(a.kind, a.status),
				variant: "subtle",
				label: i(o)(i(E)(a.kind, a.status), a.status ?? ""),
				"data-status": a.status ?? "none",
				"data-testid": "box-office-status"
			}, null, 8, [
				"color",
				"label",
				"data-status"
			]);
		};
	}
});
export { h as S, b as _, d as a, O as b, p as c, C as d, x as f, S as g, v as h, l as i, m as l, k as m, j as n, c as o, M as p, u as r, f as s, N as t, _ as u, g as v, D as x, A as y };
