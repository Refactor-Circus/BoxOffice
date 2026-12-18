import { _ as e, d as t, h as n, t as r, u as i, v as a } from "./chunks/BoxOfficeStatusBadge-CANRCCE7.js";
import { UEmpty as o, ULink as s, USkeleton as c } from "@refactor-circus/atrium/ui";
import { Fragment as l, createBlock as u, createElementBlock as d, createElementVNode as f, createTextVNode as p, createVNode as m, defineComponent as h, openBlock as g, renderList as _, renderSlot as v, toDisplayString as y, unref as b, withCtx as x } from "vue";
import { AtriumErrorCard as S, AtriumNoAccess as C, AtriumStat as w, defineAtriumModule as T, mergeAtriumMessages as E, useIntegrationQuery as D } from "@refactor-circus/atrium";
import { useI18n as O } from "vue-i18n";
// src/components/BoxOfficeWidget.vue?vue&type=script&setup=true&lang.ts
var k = { class: "flex flex-col gap-3" }, A = { class: "text-sm font-medium" }, j = {
	key: 1,
	class: "flex flex-col gap-2"
}, M = /* @__PURE__ */ h({
	__name: "BoxOfficeWidget",
	props: {
		title: {},
		countLabel: {},
		empty: {},
		emptyIcon: {},
		query: {}
	},
	setup(e) {
		let { t } = O();
		return (n, r) => {
			let i = C, a = S, s = c, p = w, h = o;
			return g(), d("div", k, [f("p", A, y(e.title), 1), e.query.forbidden.value ? (g(), u(i, {
				key: 0,
				compact: ""
			})) : e.query.status.value === "error" ? (g(), u(a, {
				key: 1,
				message: b(t)("atrium.widget.failed")
			}, null, 8, ["message"])) : e.query.data.value === null ? (g(), u(s, {
				key: 2,
				class: "h-10"
			})) : (g(), d(l, { key: 3 }, [m(p, {
				label: e.countLabel,
				value: e.query.data.value.meta.total,
				tone: e.query.data.value.meta.total > 0 ? "warning" : "neutral",
				"data-testid": "box-office-widget-total"
			}, null, 8, [
				"label",
				"value",
				"tone"
			]), e.query.data.value.data.length === 0 ? (g(), u(h, {
				key: 0,
				icon: e.emptyIcon,
				title: e.empty,
				size: "xs",
				variant: "naked",
				"data-testid": "box-office-widget-empty"
			}, null, 8, ["icon", "title"])) : (g(), d("ul", j, [(g(!0), d(l, null, _(e.query.data.value.data.slice(0, 5), (e, t) => (g(), d("li", {
				key: t,
				class: "flex items-center justify-between gap-2 text-sm",
				"data-testid": "box-office-widget-item"
			}, [v(n.$slots, "item", { item: e })]))), 128))]))], 64))]);
		};
	}
}), N = { class: "shrink-0 text-muted" }, P = /* @__PURE__ */ h({
	__name: "BoxOfficeAwaitingCapture",
	props: {
		data: {},
		settings: {}
	},
	setup(t) {
		let { t: n, locale: r } = O(), o = D("box-office", "box-office.payments.index:requires_capture", async (e) => i(await e.GET("/payments", { params: { query: {
			status: "requires_capture",
			per_page: 5
		} } })));
		return (t, i) => {
			let c = s;
			return g(), u(M, {
				title: b(n)("box-office.widgets.awaiting_capture"),
				"count-label": b(n)("box-office.widgets.awaiting_capture_count"),
				empty: b(n)("box-office.widgets.awaiting_capture_none"),
				"empty-icon": "i-lucide-hand-coins",
				query: b(o),
				"data-testid": "box-office-awaiting-capture"
			}, {
				item: x(({ item: t }) => [m(c, {
					to: b(a)(t.id),
					class: "truncate underline-offset-2 hover:underline"
				}, {
					default: x(() => [p(y(t.merchant_reference || t.id), 1)]),
					_: 2
				}, 1032, ["to"]), f("span", N, y(b(e)(t.amount_capturable, b(r))), 1)]),
				_: 1
			}, 8, [
				"title",
				"count-label",
				"empty",
				"query"
			]);
		};
	}
}), F = /* @__PURE__ */ h({
	__name: "BoxOfficeFollowUpsAttention",
	props: {
		data: {},
		settings: {}
	},
	setup(e) {
		let { t } = O(), o = D("box-office", "box-office.follow-ups.index:needs_attention", async (e) => i(await e.GET("/follow-ups", { params: { query: {
			needs_attention: n(1),
			per_page: 5
		} } })));
		return (e, n) => {
			let i = s;
			return g(), u(M, {
				title: b(t)("box-office.widgets.follow_ups_attention"),
				"count-label": b(t)("box-office.widgets.follow_ups_attention_count"),
				empty: b(t)("box-office.widgets.follow_ups_attention_none"),
				"empty-icon": "i-lucide-list-checks",
				query: b(o),
				"data-testid": "box-office-follow-ups-attention"
			}, {
				item: x(({ item: e }) => [m(i, {
					to: b(a)(e.payment),
					class: "truncate underline-offset-2 hover:underline"
				}, {
					default: x(() => [p(y(e.name) + " · " + y(e.payment), 1)]),
					_: 2
				}, 1032, ["to"]), m(r, {
					kind: "follow_up",
					status: e.state
				}, null, 8, ["status"])]),
				_: 1
			}, 8, [
				"title",
				"count-label",
				"empty",
				"query"
			]);
		};
	}
}), I = { class: "shrink-0 text-muted" }, L = /* @__PURE__ */ h({
	__name: "BoxOfficeWebhookFailures",
	props: {
		data: {},
		settings: {}
	},
	setup(e) {
		let { t: n, locale: r } = O(), a = D("box-office", "box-office.gateway-events.index:failed", async (e) => i(await e.GET("/gateway-events", { params: { query: {
			status: "failed",
			per_page: 5
		} } })));
		function o(e) {
			return `/box-office/gateway-events?${new URLSearchParams({
				status: "failed",
				category: e.category,
				gateway: e.gateway
			}).toString()}`;
		}
		return (e, i) => {
			let c = s;
			return g(), u(M, {
				title: b(n)("box-office.widgets.webhook_failures"),
				"count-label": b(n)("box-office.widgets.webhook_failures_count"),
				empty: b(n)("box-office.widgets.webhook_failures_none"),
				"empty-icon": "i-lucide-inbox",
				query: b(a),
				"data-testid": "box-office-webhook-failures"
			}, {
				item: x(({ item: e }) => [m(c, {
					to: o(e),
					class: "truncate underline-offset-2 hover:underline"
				}, {
					default: x(() => [p(y(e.type) + " · " + y(e.gateway), 1)]),
					_: 2
				}, 1032, ["to"]), f("span", I, y(b(t)(e.created_at, b(r))), 1)]),
				_: 1
			}, 8, [
				"title",
				"count-label",
				"empty",
				"query"
			]);
		};
	}
}), R = { "box-office": {
	retry: "Retry",
	filter: "Filter",
	reset: "Reset",
	yes: "Yes",
	no: "No",
	forbidden: "You may not make this change.",
	required_note: "Fields marked * are required.",
	any_status: "Any status",
	any_category: "Any category",
	any_state: "Any state",
	any_outcome: "Any outcome",
	status: {
		payment: {
			requires_payment_method: "Awaiting a method",
			requires_action: "Awaiting the shopper",
			processing: "Processing",
			requires_capture: "Awaiting capture",
			succeeded: "Succeeded",
			canceled: "Voided",
			failed: "Failed",
			unknown: "Outcome unknown",
			none: "No status"
		},
		capture: {
			pending: "Pending",
			succeeded: "Succeeded",
			failed: "Failed",
			unknown: "Outcome unknown",
			none: "No status"
		},
		refund: {
			pending: "Pending",
			succeeded: "Succeeded",
			failed: "Failed",
			canceled: "Canceled",
			unknown: "Outcome unknown",
			none: "No status"
		},
		dispute: {
			needs_response: "Needs a response",
			under_review: "Under review",
			won: "Won",
			lost: "Lost",
			accepted: "Accepted",
			none: "No status"
		},
		event: {
			pending: "Pending",
			processed: "Processed",
			ignored: "Ignored",
			mismatch: "Mismatch",
			unmatched: "Unmatched",
			failed: "Failed",
			unsupported: "Unsupported",
			requires_reconciliation: "Needs reconciliation",
			none: "No status"
		},
		follow_up: {
			pending: "Pending",
			sending: "Sending",
			delivered: "Delivered",
			unknown: "Outcome unknown",
			failed: "Failed",
			none: "No state"
		},
		recovery: {
			previewed: "Previewed",
			refused: "Refused",
			applied: "Applied",
			not_applied: "Not applied",
			none: "No outcome"
		},
		method: {
			active: "Active",
			disabled: "Disabled",
			none: "No status"
		}
	},
	category: {
		payment: "Payment",
		capture: "Capture",
		cancel: "Void",
		refund: "Refund",
		dispute: "Dispute",
		token: "Token",
		other: "Other"
	},
	refund_reason: {
		duplicate: "Duplicate",
		fraudulent: "Fraudulent",
		requested_by_customer: "Requested by the customer",
		other: "Other"
	},
	reconciliation: {
		matched: "Matched",
		pending: "Pending",
		not_found: "Not found",
		mismatch: "Mismatch",
		failed: "Check failed",
		unavailable: "Unavailable"
	},
	payments: {
		title: "Payments",
		all: "All payments",
		filters: "Filter payments",
		reference: "Reference",
		status: "Status",
		amount: "Amount",
		payable_type: "Payable type",
		created: "Created",
		none: "No payments match.",
		load_failed: "The payments failed to load."
	},
	payment: {
		heading: "Payment",
		not_found: "This payment does not exist.",
		load_failed: "The payment failed to load.",
		amount: "Amount",
		captured: "Captured",
		refunded: "Refunded",
		disputed: "Disputed",
		capturable: "Capturable",
		method: "Method",
		no_method: "No method",
		payable_type: "Payable type",
		gateway: "Gateway",
		id: "Payment id",
		created: "Created",
		lines: "Lines",
		line: "Line",
		quantity: "Quantity",
		no_lines: "No lines.",
		captures: "Captures",
		no_captures: "No captures.",
		status: "Status",
		final: "Final",
		refunds: "Refunds",
		no_refunds: "No refunds.",
		reason: "Reason",
		disputes: "Disputes",
		no_disputes: "No disputes.",
		evidence_due: "Evidence due by"
	},
	actions: {
		title: "Actions",
		none: "Nothing can be captured, voided or refunded on this payment.",
		capture: "Capture",
		capture_amount: "Amount to capture ({currency})",
		capturable: "Up to {amount}",
		captured: "{amount} captured.",
		void: "Void",
		void_reason: "Reason",
		void_confirm: "Void payment {payment}? Its authorised funds are released and it can no longer be captured.",
		voided: "Payment voided.",
		refund: "Refund",
		refund_amount: "Amount to refund ({currency})",
		refundable: "Up to {amount}",
		refund_reason: "Reason",
		no_reason: "No reason",
		refunded: "{amount} refunded.",
		invalid_amount: "Enter a positive amount, with no more decimals than the currency has."
	},
	approval: {
		title: "Approve this change",
		description: "This change needs your approval. Enter the one-time code to go ahead.",
		sent_to: "We sent a code to {destination}.",
		by_method: "Approve with your {method} code.",
		expires: "The code expires {date}.",
		code: "Approval code",
		approve: "Approve",
		resend: "Send a new code",
		resent: "A new code is on its way.",
		cancel: "Cancel"
	},
	timeline: {
		title: "Timeline",
		none: "No gateway events yet.",
		load_failed: "The timeline failed to load."
	},
	methods: {
		title: "Payment methods",
		yours: "Showing your saved payment methods.",
		of_payer: "Showing the payment methods of {type} {id}.",
		payer_label: "Show another payer's payment methods",
		payer_type: "Payer type",
		payer_id: "Payer id",
		payer_hint: "The payer's morph alias, such as user.",
		show_payer: "Show payer",
		show_yours: "Show mine",
		brand: "Brand",
		last_four: "Last four",
		expiry: "Expiry",
		type: "Type",
		status: "Status",
		actions: "Actions",
		remove: "Remove",
		remove_named: "Remove {method}",
		remove_confirm: "Remove {method}? It can never be charged again.",
		removed: "{method} removed.",
		none: "No saved payment methods.",
		load_failed: "The payment methods failed to load."
	},
	events: {
		title: "Webhook inbox",
		filters: "Filter gateway events",
		status: "Status",
		category: "Category",
		gateway: "Gateway",
		event: "Event",
		received: "Received",
		actions: "Actions",
		replay: "Replay",
		replay_named: "Replay {event} ({id})",
		replayed: "{event} replayed: {status}.",
		none: "No gateway events match.",
		load_failed: "The gateway events failed to load."
	},
	follow_ups: {
		title: "Follow-ups",
		filters: "Filter follow-ups",
		payment: "Payment",
		name: "Name",
		state: "State",
		attempts: "Attempts",
		reconciliation: "Status check",
		updated: "Updated",
		needs_attention: "Needs attention",
		needs_attention_hint: "Failed, or with an unknown outcome.",
		none: "No follow-ups match.",
		load_failed: "The follow-ups failed to load."
	},
	recoveries: {
		title: "Recovery runs",
		filters: "Filter recovery runs",
		payment: "Payment",
		subject: "Subject",
		operation: "Operation",
		outcome: "Outcome",
		actor: "Operator",
		run_at: "Run at",
		subject_type: {
			payment: "Payment",
			follow_up: "Follow-up",
			capture: "Capture",
			refund: "Refund"
		},
		none: "No recovery runs match.",
		load_failed: "The recovery runs failed to load."
	},
	widgets: {
		awaiting_capture: "Awaiting capture",
		awaiting_capture_count: "Payments awaiting capture",
		awaiting_capture_none: "No payments await capture.",
		webhook_failures: "Webhook failures",
		webhook_failures_count: "Failed gateway events",
		webhook_failures_none: "No gateway events failed.",
		follow_ups_attention: "Follow-ups needing attention",
		follow_ups_attention_count: "Follow-ups needing attention",
		follow_ups_attention_none: "No follow-ups need attention."
	}
} }, z = [
	{
		path: "/box-office/payments/:payment",
		name: "box-office-payments-payment",
		component: () => import("./chunks/_payment_-DU6RgOuJ.js")
	},
	{
		path: "/box-office/payments",
		name: "box-office-payments",
		component: () => import("./chunks/payments-Bk62IsLU.js")
	},
	{
		path: "/box-office/methods",
		name: "box-office-methods",
		component: () => import("./chunks/methods-DhsoCgae.js")
	},
	{
		path: "/box-office/gateway-events",
		name: "box-office-gateway-events",
		component: () => import("./chunks/gateway-events-xPXeSK6O.js")
	},
	{
		path: "/box-office/follow-ups",
		name: "box-office-follow-ups",
		component: () => import("./chunks/follow-ups-CX2N5Nlx.js")
	},
	{
		path: "/box-office/recoveries",
		name: "box-office-recoveries",
		component: () => import("./chunks/recoveries-kYm0xH1f.js")
	}
], B = {
	"box-office.payments": "box-office-payments",
	"box-office.payment": "box-office-payments-payment",
	"box-office.methods": "box-office-methods",
	"box-office.gateway-events": "box-office-gateway-events",
	"box-office.follow-ups": "box-office-follow-ups",
	"box-office.recoveries": "box-office-recoveries"
}, V = T({
	key: "box-office",
	routes: z,
	screens: B,
	widgets: {
		"box-office.awaiting-capture": P,
		"box-office.webhook-failures": L,
		"box-office.follow-ups-attention": F
	},
	messages: { en: E(R) }
});
export { V as default, B as screens };
