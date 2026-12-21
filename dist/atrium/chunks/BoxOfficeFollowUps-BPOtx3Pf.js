import { n as e, r as t, t as n } from "./useBoxOfficeList-C4koGbwd.js";
import { a as r, d as i, h as a, t as o, v as s } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as c, UCheckbox as l, UEmpty as u, UForm as d, UFormField as f, UInput as p, ULink as m, UTable as h } from "@refactor-circus/atrium/ui";
import { computed as g, createBlock as _, createCommentVNode as v, createElementBlock as y, createElementVNode as b, createTextVNode as x, createVNode as S, defineComponent as C, openBlock as w, toDisplayString as T, unref as E, withCtx as D } from "vue";
import { AtriumSelect as O } from "@refactor-circus/atrium";
import { useI18n as k } from "vue-i18n";
// src/components/BoxOfficeFollowUps.vue?vue&type=script&setup=true&lang.ts
var A = {
	key: 0,
	class: "flex flex-col gap-4",
	"data-testid": "box-office-follow-ups"
}, j = {
	key: 0,
	class: "font-medium"
}, M = { class: "mt-field-label flex gap-2" }, N = { class: "flex flex-col gap-1" }, P = {
	key: 0,
	class: "text-xs text-muted"
}, F = /* @__PURE__ */ C({
	__name: "BoxOfficeFollowUps",
	props: { payment: {} },
	setup(C) {
		let F = C, { t: I, locale: L } = k(), R = e({
			filters: {
				state: "",
				name: "",
				needs_attention: !1
			},
			syncQuery: F.payment === void 0,
			fetch: (e, t, r, i) => e.GET("/follow-ups", { params: { query: {
				per_page: i,
				payment: F.payment,
				state: n(t.state),
				name: n(t.name),
				...t.needs_attention ? { needs_attention: a(1) } : {},
				...r > 1 ? { page: r } : {}
			} } })
		}), { filters: z } = R, B = g(() => r.map((e) => ({
			value: e,
			label: I(`box-office.status.follow_up.${e}`)
		}))), V = g(() => [
			...F.payment === void 0 ? [{
				id: "payment",
				header: I("box-office.follow_ups.payment")
			}] : [],
			{
				id: "name",
				header: I("box-office.follow_ups.name")
			},
			{
				id: "state",
				header: I("box-office.follow_ups.state")
			},
			{
				id: "attempts",
				header: I("box-office.follow_ups.attempts")
			},
			{
				id: "reconciliation",
				header: I("box-office.follow_ups.reconciliation")
			},
			{
				id: "updated_at",
				header: I("box-office.follow_ups.updated")
			}
		]);
		return R.load(), (e, n) => {
			let r = O, a = f, g = p, k = l, F = c, H = d, U = u, W = m, G = h;
			return C.payment === void 0 || !E(R).forbidden.value ? (w(), y("div", A, [
				C.payment === void 0 ? v("", !0) : (w(), y("h2", j, T(E(I)("box-office.follow_ups.title")), 1)),
				C.payment === void 0 && !E(R).forbidden.value ? (w(), _(H, {
					key: 1,
					state: E(z),
					role: "search",
					"aria-label": E(I)("box-office.follow_ups.filters"),
					class: "grid items-start gap-3 sm:grid-cols-4",
					"data-testid": "box-office-filters",
					onSubmit: E(R).applyFilters
				}, {
					default: D(() => [
						S(a, {
							label: E(I)("box-office.follow_ups.state"),
							name: "state"
						}, {
							default: D(() => [S(r, {
								modelValue: E(z).state,
								"onUpdate:modelValue": n[0] ||= (e) => E(z).state = e,
								items: E(B),
								blank: E(I)("box-office.any_state"),
								class: "w-full",
								"data-testid": "box-office-filter-state"
							}, null, 8, [
								"modelValue",
								"items",
								"blank"
							])]),
							_: 1
						}, 8, ["label"]),
						S(a, {
							label: E(I)("box-office.follow_ups.name"),
							name: "name"
						}, {
							default: D(() => [S(g, {
								modelValue: E(z).name,
								"onUpdate:modelValue": n[1] ||= (e) => E(z).name = e,
								class: "w-full",
								"data-testid": "box-office-filter-name"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label"]),
						S(k, {
							modelValue: E(z).needs_attention,
							"onUpdate:modelValue": n[2] ||= (e) => E(z).needs_attention = e,
							label: E(I)("box-office.follow_ups.needs_attention"),
							description: E(I)("box-office.follow_ups.needs_attention_hint"),
							class: "mt-field-label",
							"data-testid": "box-office-filter-needs-attention"
						}, null, 8, [
							"modelValue",
							"label",
							"description"
						]),
						b("div", M, [S(F, {
							type: "submit",
							variant: "outline",
							icon: "i-lucide-search",
							label: E(I)("box-office.filter"),
							"data-testid": "box-office-filter"
						}, null, 8, ["label"]), S(F, {
							color: "neutral",
							variant: "ghost",
							icon: "i-lucide-x",
							label: E(I)("box-office.reset"),
							"data-testid": "box-office-reset",
							onClick: E(R).resetFilters
						}, null, 8, ["label", "onClick"])])
					]),
					_: 1
				}, 8, [
					"state",
					"aria-label",
					"onSubmit"
				])) : v("", !0),
				S(t, {
					loaded: E(R).loaded.value,
					failed: E(R).failed.value,
					forbidden: E(R).forbidden.value,
					total: E(R).total.value,
					page: E(R).page.value,
					"per-page": E(R).perPage,
					"failed-title": E(I)("box-office.follow_ups.load_failed"),
					onRetry: E(R).load,
					onPage: E(R).goTo
				}, {
					default: D(() => [S(G, {
						data: E(R).rows.value,
						columns: E(V),
						caption: E(I)("box-office.follow_ups.title"),
						class: "rounded-md border border-default",
						"data-testid": "box-office-follow-ups-table"
					}, {
						empty: D(() => [S(U, {
							icon: "i-lucide-list-checks",
							title: E(I)("box-office.follow_ups.none"),
							variant: "naked",
							"data-testid": "box-office-no-follow-ups"
						}, null, 8, ["title"])]),
						"payment-cell": D(({ row: e }) => [S(W, {
							to: E(s)(e.original.payment),
							class: "underline-offset-2 hover:underline",
							"data-testid": "box-office-payment-link"
						}, {
							default: D(() => [x(T(e.original.payment), 1)]),
							_: 2
						}, 1032, ["to"])]),
						"name-cell": D(({ row: e }) => [x(T(e.original.name), 1)]),
						"state-cell": D(({ row: e }) => [b("span", N, [S(o, {
							kind: "follow_up",
							status: e.original.state
						}, null, 8, ["status"]), e.original.error_code ? (w(), y("span", P, T(e.original.error_code), 1)) : v("", !0)])]),
						"attempts-cell": D(({ row: e }) => [x(T(e.original.attempts), 1)]),
						"reconciliation-cell": D(({ row: e }) => [x(T(e.original.reconciliation ? E(I)(`box-office.reconciliation.${e.original.reconciliation}`, e.original.reconciliation) : ""), 1)]),
						"updated_at-cell": D(({ row: e }) => [x(T(E(i)(e.original.updated_at, E(L))), 1)]),
						_: 1
					}, 8, [
						"data",
						"columns",
						"caption"
					])]),
					_: 1
				}, 8, [
					"loaded",
					"failed",
					"forbidden",
					"total",
					"page",
					"per-page",
					"failed-title",
					"onRetry",
					"onPage"
				])
			])) : v("", !0);
		};
	}
});
export { F as t };
