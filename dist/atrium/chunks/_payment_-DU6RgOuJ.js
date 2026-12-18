import { t as e } from "./BoxOfficeFollowUps-BPOtx3Pf.js";
import { t } from "./BoxOfficeApprovalDialog-CIMT4P52.js";
import { n, t as r } from "./useBoxOfficeWrite-BXs12sxj.js";
import { S as i, _ as a, b as o, c as s, d as c, f as l, g as u, t as d, u as f, x as p } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { t as m } from "./BoxOfficeRecoveries-CfuP2505.js";
import { UButton as h, UCard as g, UDashboardNavbar as _, UDashboardPanel as v, UEmpty as y, UForm as b, UFormField as x, UInput as S, USkeleton as C, UTable as w } from "@refactor-circus/atrium/ui";
import { Fragment as T, computed as E, createBlock as D, createCommentVNode as O, createElementBlock as k, createElementVNode as A, createTextVNode as j, createVNode as M, defineComponent as N, openBlock as P, reactive as F, ref as I, renderList as L, shallowRef as R, toDisplayString as z, unref as B, watch as V, withCtx as H } from "vue";
import { AtriumIntegrationScreen as U, AtriumNoAccess as W, AtriumSelect as G, AtriumState as K, atriumStatus as q, useHead as J } from "@refactor-circus/atrium";
import { useI18n as Y } from "vue-i18n";
import { useRoute as X } from "vue-router";
// src/components/BoxOfficePaymentActions.vue?vue&type=script&setup=true&lang.ts
var ee = { class: "font-medium" }, te = { class: "flex flex-col gap-6" }, ne = {
	key: 0,
	class: "text-sm text-muted",
	"data-testid": "box-office-no-actions"
}, re = {
	key: 1,
	class: "text-sm text-muted"
}, ie = { class: "text-sm font-medium" }, ae = { class: "text-sm font-medium" }, oe = { class: "text-sm font-medium" }, Z = /* @__PURE__ */ N({
	__name: "BoxOfficePaymentActions",
	props: { payment: {} },
	emits: ["changed"],
	setup(e, { emit: c }) {
		let d = e, f = c, { t: m, locale: _ } = Y(), v = i(), y = r(), C = r(), w = r(), T = I(null), j = E(() => d.payment.status === "requires_capture" && d.payment.amount_capturable.value > 0), N = E(() => p(d.payment)), L = E(() => o(d.payment)), R = E(() => L.value.value > 0), U = F({ amount: "" }), W = F({ reason: "" }), K = F({
			amount: "",
			reason: ""
		}), q = F({
			capture: null,
			refund: null
		}), J = E(() => s.map((e) => ({
			value: e,
			label: m(`box-office.refund_reason.${e}`)
		})));
		V(() => [
			d.payment.id,
			d.payment.amount_capturable.value,
			L.value.value
		], () => {
			U.amount = l(d.payment.amount_capturable), K.amount = l(L.value);
		}, { immediate: !0 });
		async function X() {
			T.value = null, q.capture = null;
			let e = d.payment.amount_capturable.currency, t = u(U.amount, e);
			if (t === null) {
				q.capture = m("box-office.actions.invalid_amount");
				return;
			}
			if (!v) return;
			let n = { amount: {
				value: t,
				currency: e
			} };
			await y.run((e, t) => v.POST("/payments/{payment}/captures", {
				params: {
					path: { payment: d.payment.id },
					header: { "Idempotency-Key": t }
				},
				body: {
					...n,
					...e
				}
			})) && (T.value = m("box-office.actions.captured", { amount: a(n.amount, _.value) }), f("changed"));
		}
		async function Z() {
			if (T.value = null, !v || !window.confirm(m("box-office.actions.void_confirm", { payment: d.payment.merchant_reference || d.payment.id }))) return;
			let e = W.reason.trim(), t = { reason: e === "" ? null : e };
			await C.run((e, n) => v.POST("/payments/{payment}/cancel", {
				params: {
					path: { payment: d.payment.id },
					header: { "Idempotency-Key": n }
				},
				body: {
					...t,
					...e
				}
			})) && (W.reason = "", T.value = m("box-office.actions.voided"), f("changed"));
		}
		async function Q() {
			T.value = null, q.refund = null;
			let e = L.value.currency, t = u(K.amount, e);
			if (t === null) {
				q.refund = m("box-office.actions.invalid_amount");
				return;
			}
			if (!v) return;
			let n = {
				amount: {
					value: t,
					currency: e
				},
				reason: K.reason === "" ? null : K.reason
			};
			await w.run((e, t) => v.POST("/payments/{payment}/refunds", {
				params: {
					path: { payment: d.payment.id },
					header: { "Idempotency-Key": t }
				},
				body: {
					...n,
					...e
				}
			})) && (K.reason = "", T.value = m("box-office.actions.refunded", { amount: a(n.amount, _.value) }), f("changed"));
		}
		return (r, i) => {
			let o = S, s = x, c = h, l = b, u = G, d = g;
			return P(), D(d, { "data-testid": "box-office-payment-actions" }, {
				header: H(() => [A("h2", ee, z(B(m)("box-office.actions.title")), 1)]),
				default: H(() => [
					A("div", te, [
						M(n, {
							notice: B(T),
							message: B(y).message.value ?? B(C).message.value ?? B(w).message.value,
							forbidden: B(y).forbidden.value || B(C).forbidden.value || B(w).forbidden.value
						}, null, 8, [
							"notice",
							"message",
							"forbidden"
						]),
						!B(j) && !B(N) && !B(R) ? (P(), k("p", ne, z(B(m)("box-office.actions.none")), 1)) : O("", !0),
						B(j) || B(R) ? (P(), k("p", re, z(B(m)("box-office.required_note")), 1)) : O("", !0),
						B(j) ? (P(), D(l, {
							key: 2,
							state: B(U),
							class: "flex flex-col gap-3",
							"data-testid": "box-office-capture-form",
							onSubmit: X
						}, {
							default: H(() => [
								A("h3", ie, z(B(m)("box-office.actions.capture")), 1),
								M(s, {
									label: B(m)("box-office.actions.capture_amount", { currency: e.payment.amount_capturable.currency }),
									name: "amount",
									required: "",
									hint: B(m)("box-office.actions.capturable", { amount: B(a)(e.payment.amount_capturable, B(_)) }),
									error: B(q).capture ?? B(y).error("amount")
								}, {
									default: H(() => [M(o, {
										modelValue: B(U).amount,
										"onUpdate:modelValue": i[0] ||= (e) => B(U).amount = e,
										required: "",
										inputmode: "decimal",
										class: "w-full",
										"data-testid": "box-office-capture-amount"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, [
									"label",
									"hint",
									"error"
								]),
								M(c, {
									type: "submit",
									icon: "i-lucide-hand-coins",
									label: B(m)("box-office.actions.capture"),
									loading: B(y).busy.value,
									class: "self-start",
									"data-testid": "box-office-capture"
								}, null, 8, ["label", "loading"])
							]),
							_: 1
						}, 8, ["state"])) : O("", !0),
						B(N) ? (P(), D(l, {
							key: 3,
							state: B(W),
							class: "flex flex-col gap-3",
							"data-testid": "box-office-void-form",
							onSubmit: Z
						}, {
							default: H(() => [
								A("h3", ae, z(B(m)("box-office.actions.void")), 1),
								M(s, {
									label: B(m)("box-office.actions.void_reason"),
									name: "reason",
									error: B(C).error("reason")
								}, {
									default: H(() => [M(o, {
										modelValue: B(W).reason,
										"onUpdate:modelValue": i[1] ||= (e) => B(W).reason = e,
										maxlength: "255",
										class: "w-full",
										"data-testid": "box-office-void-reason"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, ["label", "error"]),
								M(c, {
									type: "submit",
									color: "error",
									variant: "outline",
									icon: "i-lucide-ban",
									label: B(m)("box-office.actions.void"),
									loading: B(C).busy.value,
									class: "self-start",
									"data-testid": "box-office-void"
								}, null, 8, ["label", "loading"])
							]),
							_: 1
						}, 8, ["state"])) : O("", !0),
						B(R) ? (P(), D(l, {
							key: 4,
							state: B(K),
							class: "flex flex-col gap-3",
							"data-testid": "box-office-refund-form",
							onSubmit: Q
						}, {
							default: H(() => [
								A("h3", oe, z(B(m)("box-office.actions.refund")), 1),
								M(s, {
									label: B(m)("box-office.actions.refund_amount", { currency: B(L).currency }),
									name: "amount",
									required: "",
									hint: B(m)("box-office.actions.refundable", { amount: B(a)(B(L), B(_)) }),
									error: B(q).refund ?? B(w).error("amount")
								}, {
									default: H(() => [M(o, {
										modelValue: B(K).amount,
										"onUpdate:modelValue": i[2] ||= (e) => B(K).amount = e,
										required: "",
										inputmode: "decimal",
										class: "w-full",
										"data-testid": "box-office-refund-amount"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, [
									"label",
									"hint",
									"error"
								]),
								M(s, {
									label: B(m)("box-office.actions.refund_reason"),
									name: "reason",
									error: B(w).error("reason")
								}, {
									default: H(() => [M(u, {
										modelValue: B(K).reason,
										"onUpdate:modelValue": i[3] ||= (e) => B(K).reason = e,
										items: B(J),
										blank: B(m)("box-office.actions.no_reason"),
										class: "w-full",
										"data-testid": "box-office-refund-reason"
									}, null, 8, [
										"modelValue",
										"items",
										"blank"
									])]),
									_: 1
								}, 8, ["label", "error"]),
								M(c, {
									type: "submit",
									icon: "i-lucide-undo-2",
									label: B(m)("box-office.actions.refund"),
									loading: B(w).busy.value,
									class: "self-start",
									"data-testid": "box-office-refund"
								}, null, 8, ["label", "loading"])
							]),
							_: 1
						}, 8, ["state"])) : O("", !0)
					]),
					M(t, { write: B(y) }, null, 8, ["write"]),
					M(t, { write: B(C) }, null, 8, ["write"]),
					M(t, { write: B(w) }, null, 8, ["write"])
				]),
				_: 1
			});
		};
	}
}), Q = { class: "font-medium" }, se = {
	key: 4,
	class: "flex flex-col divide-y divide-default text-sm"
}, ce = { class: "flex min-w-0 flex-col" }, le = { class: "font-medium" }, ue = { class: "text-muted" }, de = /* @__PURE__ */ N({
	__name: "BoxOfficePaymentTimeline",
	props: { paymentId: {} },
	setup(e, { expose: t }) {
		let n = e, { t: r, locale: o } = Y(), s = i(), l = R([]), u = I(!1), p = I(!1), m = I(!1);
		async function _() {
			if (!s) u.value = !0;
			else try {
				l.value = f(await s.GET("/payments/{payment}/events", { params: {
					path: { payment: n.paymentId },
					query: { per_page: 100 }
				} })).data, p.value = !1, m.value = !1;
			} catch (e) {
				m.value = q(e) === 403, p.value = !m.value;
			} finally {
				u.value = !0;
			}
		}
		return t({ reload: _ }), _(), (e, t) => {
			let n = W, i = C, s = h, f = K, v = y, b = g;
			return P(), D(b, { "data-testid": "box-office-timeline" }, {
				header: H(() => [A("h2", Q, z(B(r)("box-office.timeline.title")), 1)]),
				default: H(() => [B(m) ? (P(), D(n, {
					key: 0,
					compact: ""
				})) : B(u) ? B(p) ? (P(), D(f, {
					key: 2,
					kind: "error",
					compact: "",
					title: B(r)("box-office.timeline.load_failed")
				}, {
					default: H(() => [M(s, {
						size: "sm",
						variant: "outline",
						icon: "i-lucide-refresh-cw",
						label: B(r)("box-office.retry"),
						onClick: t[0] ||= (e) => _()
					}, null, 8, ["label"])]),
					_: 1
				}, 8, ["title"])) : B(l).length === 0 ? (P(), D(v, {
					key: 3,
					icon: "i-lucide-history",
					title: B(r)("box-office.timeline.none"),
					size: "xs",
					variant: "naked",
					"data-testid": "box-office-no-events"
				}, null, 8, ["title"])) : (P(), k("ol", se, [(P(!0), k(T, null, L(B(l), (e) => (P(), k("li", {
					key: e.id,
					class: "flex flex-wrap items-center justify-between gap-2 py-2",
					"data-testid": "box-office-timeline-event"
				}, [A("span", ce, [A("span", le, z(B(r)(`box-office.category.${e.category}`, e.category)) + " · " + z(e.type), 1), A("span", ue, [
					j(z(B(c)(e.occurred_at, B(o))), 1),
					e.amount ? (P(), k(T, { key: 0 }, [j(" · " + z(B(a)(e.amount, B(o))), 1)], 64)) : O("", !0),
					e.error_code ? (P(), k(T, { key: 1 }, [j(" · " + z(e.error_code), 1)], 64)) : O("", !0)
				])]), M(d, {
					kind: "event",
					status: e.status
				}, null, 8, ["status"])]))), 128))])) : (P(), D(i, {
					key: 1,
					class: "h-16"
				}))]),
				_: 1
			});
		};
	}
}), fe = {
	class: "flex flex-col gap-4",
	"data-testid": "box-office-payment"
}, pe = { class: "flex flex-wrap items-center justify-between gap-2" }, me = {
	class: "font-medium",
	"data-testid": "box-office-payment-title"
}, he = { class: "grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]" }, ge = { class: "text-muted" }, _e = ["data-testid"], ve = { class: "text-muted" }, ye = { "data-testid": "box-office-payment-method" }, be = { class: "text-muted" }, xe = { class: "text-muted" }, Se = { class: "text-muted" }, Ce = { class: "text-muted" }, we = { class: "font-medium" }, $ = { class: "font-medium" }, Te = { class: "font-medium" }, Ee = { class: "font-medium" }, De = /* @__PURE__ */ N({
	__name: "BoxOfficePayment",
	props: { paymentId: {} },
	setup(t) {
		let n = t, { t: r, locale: o } = Y(), s = i(), l = R(null), u = I(!1), p = I(!1), _ = I(!1), v = I(!1), b = I(null);
		async function x() {
			if (!s) u.value = !0;
			else try {
				l.value = f(await s.GET("/payments/{payment}", { params: { path: { payment: n.paymentId } } })).data, p.value = !1, _.value = !1, v.value = !1;
			} catch (e) {
				let t = q(e);
				_.value = t === 403, v.value = t === 404, p.value = t !== 403 && t !== 404;
			} finally {
				u.value = !0;
			}
		}
		async function S() {
			await Promise.all([x(), b.value?.reload()]);
		}
		let N = E(() => {
			let e = l.value?.method;
			return e ? [e.brand ?? e.type, e.last_four ? `•••• ${e.last_four}` : null].filter(Boolean).join(" ") : r("box-office.payment.no_method");
		}), F = E(() => l.value === null ? [] : [
			{
				key: "amount",
				label: r("box-office.payment.amount"),
				value: l.value.amount
			},
			{
				key: "captured",
				label: r("box-office.payment.captured"),
				value: l.value.amount_captured
			},
			{
				key: "refunded",
				label: r("box-office.payment.refunded"),
				value: l.value.amount_refunded
			},
			{
				key: "disputed",
				label: r("box-office.payment.disputed"),
				value: l.value.amount_disputed
			},
			{
				key: "capturable",
				label: r("box-office.payment.capturable"),
				value: l.value.amount_capturable
			}
		]), V = E(() => [
			{
				id: "description",
				header: r("box-office.payment.line")
			},
			{
				id: "quantity",
				header: r("box-office.payment.quantity")
			},
			{
				id: "amount",
				header: r("box-office.payment.amount")
			}
		]), U = E(() => [
			{
				id: "amount",
				header: r("box-office.payment.amount")
			},
			{
				id: "status",
				header: r("box-office.payment.status")
			},
			{
				id: "final",
				header: r("box-office.payment.final")
			},
			{
				id: "created_at",
				header: r("box-office.payment.created")
			}
		]), G = E(() => [
			{
				id: "amount",
				header: r("box-office.payment.amount")
			},
			{
				id: "reason",
				header: r("box-office.payment.reason")
			},
			{
				id: "status",
				header: r("box-office.payment.status")
			},
			{
				id: "created_at",
				header: r("box-office.payment.created")
			}
		]), J = E(() => [
			{
				id: "amount",
				header: r("box-office.payment.amount")
			},
			{
				id: "reason",
				header: r("box-office.payment.reason")
			},
			{
				id: "status",
				header: r("box-office.payment.status")
			},
			{
				id: "evidence_due_by",
				header: r("box-office.payment.evidence_due")
			}
		]);
		return x(), (n, i) => {
			let s = W, f = C, E = K, I = h, R = g, q = y, Y = w;
			return P(), k("div", fe, [B(_) ? (P(), D(s, { key: 0 })) : B(u) ? B(v) ? (P(), D(E, {
				key: 2,
				kind: "empty",
				title: B(r)("box-office.payment.not_found"),
				"data-testid": "box-office-not-found"
			}, null, 8, ["title"])) : B(p) ? (P(), D(E, {
				key: 3,
				kind: "error",
				title: B(r)("box-office.payment.load_failed"),
				"data-testid": "box-office-load-error"
			}, {
				default: H(() => [M(I, {
					size: "sm",
					variant: "outline",
					icon: "i-lucide-refresh-cw",
					label: B(r)("box-office.retry"),
					"data-testid": "box-office-retry",
					onClick: i[0] ||= (e) => x()
				}, null, 8, ["label"])]),
				_: 1
			}, 8, ["title"])) : B(l) ? (P(), k(T, { key: 4 }, [
				M(R, { "data-testid": "box-office-payment-summary" }, {
					header: H(() => [A("div", pe, [A("h2", me, z(B(l).merchant_reference || B(l).id), 1), M(d, {
						kind: "payment",
						status: B(l).status
					}, null, 8, ["status"])])]),
					default: H(() => [A("dl", he, [
						(P(!0), k(T, null, L(B(F), (e) => (P(), k(T, { key: e.key }, [A("dt", ge, z(e.label), 1), A("dd", { "data-testid": `box-office-amount-${e.key}` }, z(B(a)(e.value, B(o))), 9, _e)], 64))), 128)),
						A("dt", ve, z(B(r)("box-office.payment.method")), 1),
						A("dd", ye, z(B(N)), 1),
						A("dt", be, z(B(r)("box-office.payment.payable_type")), 1),
						A("dd", null, z(B(l).payable_type), 1),
						A("dt", xe, z(B(r)("box-office.payment.gateway")), 1),
						A("dd", null, [j(z(B(l).gateway), 1), B(l).reference ? (P(), k(T, { key: 0 }, [j(" · " + z(B(l).reference), 1)], 64)) : O("", !0)]),
						A("dt", Se, z(B(r)("box-office.payment.id")), 1),
						A("dd", null, z(B(l).id), 1),
						A("dt", Ce, z(B(r)("box-office.payment.created")), 1),
						A("dd", null, z(B(c)(B(l).created_at, B(o))), 1)
					])]),
					_: 1
				}),
				M(Z, {
					payment: B(l),
					onChanged: S
				}, null, 8, ["payment"]),
				M(R, { "data-testid": "box-office-payment-lines" }, {
					header: H(() => [A("h2", we, z(B(r)("box-office.payment.lines")), 1)]),
					default: H(() => [M(Y, {
						data: B(l).lines ?? [],
						columns: B(V),
						caption: B(r)("box-office.payment.lines"),
						"data-testid": "box-office-lines-table"
					}, {
						empty: H(() => [M(q, {
							icon: "i-lucide-list",
							title: B(r)("box-office.payment.no_lines"),
							size: "xs",
							variant: "naked"
						}, null, 8, ["title"])]),
						"description-cell": H(({ row: e }) => [j(z(e.original.description ?? e.original.key), 1)]),
						"quantity-cell": H(({ row: e }) => [j(z(e.original.quantity), 1)]),
						"amount-cell": H(({ row: e }) => [j(z(B(a)(e.original.amount, B(o))), 1)]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}),
				M(R, { "data-testid": "box-office-payment-captures" }, {
					header: H(() => [A("h2", $, z(B(r)("box-office.payment.captures")), 1)]),
					default: H(() => [M(Y, {
						data: B(l).captures ?? [],
						columns: B(U),
						caption: B(r)("box-office.payment.captures"),
						"data-testid": "box-office-captures-table"
					}, {
						empty: H(() => [M(q, {
							icon: "i-lucide-hand-coins",
							title: B(r)("box-office.payment.no_captures"),
							size: "xs",
							variant: "naked"
						}, null, 8, ["title"])]),
						"amount-cell": H(({ row: e }) => [j(z(B(a)(e.original.amount, B(o))), 1)]),
						"status-cell": H(({ row: e }) => [M(d, {
							kind: "capture",
							status: e.original.status
						}, null, 8, ["status"])]),
						"final-cell": H(({ row: e }) => [j(z(e.original.final ? B(r)("box-office.yes") : B(r)("box-office.no")), 1)]),
						"created_at-cell": H(({ row: e }) => [j(z(B(c)(e.original.created_at, B(o))), 1)]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}),
				M(R, { "data-testid": "box-office-payment-refunds" }, {
					header: H(() => [A("h2", Te, z(B(r)("box-office.payment.refunds")), 1)]),
					default: H(() => [M(Y, {
						data: B(l).refunds ?? [],
						columns: B(G),
						caption: B(r)("box-office.payment.refunds"),
						"data-testid": "box-office-refunds-table"
					}, {
						empty: H(() => [M(q, {
							icon: "i-lucide-undo-2",
							title: B(r)("box-office.payment.no_refunds"),
							size: "xs",
							variant: "naked"
						}, null, 8, ["title"])]),
						"amount-cell": H(({ row: e }) => [j(z(B(a)(e.original.amount, B(o))), 1)]),
						"reason-cell": H(({ row: e }) => [j(z(e.original.reason ? B(r)(`box-office.refund_reason.${e.original.reason}`, e.original.reason) : ""), 1)]),
						"status-cell": H(({ row: e }) => [M(d, {
							kind: "refund",
							status: e.original.status
						}, null, 8, ["status"])]),
						"created_at-cell": H(({ row: e }) => [j(z(B(c)(e.original.created_at, B(o))), 1)]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}),
				M(R, { "data-testid": "box-office-payment-disputes" }, {
					header: H(() => [A("h2", Ee, z(B(r)("box-office.payment.disputes")), 1)]),
					default: H(() => [M(Y, {
						data: B(l).disputes ?? [],
						columns: B(J),
						caption: B(r)("box-office.payment.disputes"),
						"data-testid": "box-office-disputes-table"
					}, {
						empty: H(() => [M(q, {
							icon: "i-lucide-shield-alert",
							title: B(r)("box-office.payment.no_disputes"),
							size: "xs",
							variant: "naked"
						}, null, 8, ["title"])]),
						"amount-cell": H(({ row: e }) => [j(z(B(a)(e.original.amount, B(o))), 1)]),
						"reason-cell": H(({ row: e }) => [j(z(e.original.reason ?? ""), 1)]),
						"status-cell": H(({ row: e }) => [M(d, {
							kind: "dispute",
							status: e.original.status
						}, null, 8, ["status"])]),
						"evidence_due_by-cell": H(({ row: e }) => [j(z(B(c)(e.original.evidence_due_by, B(o))), 1)]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}),
				M(de, {
					ref_key: "timeline",
					ref: b,
					"payment-id": t.paymentId
				}, null, 8, ["payment-id"]),
				M(e, { payment: t.paymentId }, null, 8, ["payment"]),
				M(m, { payment: t.paymentId }, null, 8, ["payment"])
			], 64)) : O("", !0) : (P(), D(f, {
				key: 1,
				class: "h-48"
			}))]);
		};
	}
}), Oe = /* @__PURE__ */ N({
	__name: "[payment]",
	setup(e) {
		let { t } = Y(), n = X(), r = E(() => String(n.params.payment ?? ""));
		return J({ title: () => t("box-office.payment.heading") }), (e, n) => {
			let i = h, a = _, o = U, s = v;
			return P(), D(s, null, {
				header: H(() => [M(a, { title: B(t)("box-office.payment.heading") }, {
					leading: H(() => [M(i, {
						to: "/box-office/payments",
						color: "neutral",
						variant: "ghost",
						icon: "i-lucide-arrow-left",
						"aria-label": B(t)("box-office.payments.all")
					}, null, 8, ["aria-label"])]),
					_: 1
				}, 8, ["title"])]),
				body: H(() => [M(o, {
					"screen-key": "box-office.payment",
					record: B(r)
				}, {
					default: H(() => [(P(), D(De, {
						key: B(r),
						"payment-id": B(r)
					}, null, 8, ["payment-id"]))]),
					_: 1
				}, 8, ["record"])]),
				_: 1
			});
		};
	}
});
export { Oe as default };
