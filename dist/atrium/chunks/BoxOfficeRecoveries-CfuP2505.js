import { n as e, r as t, t as n } from "./useBoxOfficeList-C4koGbwd.js";
import { d as r, s as i, t as a, v as o } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as s, UEmpty as c, UForm as l, UFormField as u, ULink as d, UTable as f } from "@refactor-circus/atrium/ui";
import { computed as p, createBlock as m, createCommentVNode as h, createElementBlock as g, createElementVNode as _, createTextVNode as v, createVNode as y, defineComponent as b, openBlock as x, toDisplayString as S, unref as C, withCtx as w } from "vue";
import { AtriumSelect as T } from "@refactor-circus/atrium";
import { useI18n as E } from "vue-i18n";
// src/components/BoxOfficeRecoveries.vue?vue&type=script&setup=true&lang.ts
var D = {
	key: 0,
	class: "flex flex-col gap-4",
	"data-testid": "box-office-recoveries"
}, O = {
	key: 0,
	class: "font-medium"
}, k = { class: "mt-field-label flex gap-2" }, A = { class: "flex flex-col" }, j = { class: "text-xs text-muted" }, M = { class: "flex flex-col" }, N = {
	key: 0,
	class: "text-xs text-muted"
}, P = /* @__PURE__ */ b({
	__name: "BoxOfficeRecoveries",
	props: { payment: {} },
	setup(b) {
		let P = b, { t: F, locale: I } = E(), L = e({
			filters: { outcome: "" },
			syncQuery: P.payment === void 0,
			fetch: (e, t, r, i) => e.GET("/recoveries", { params: { query: {
				per_page: i,
				payment: P.payment,
				outcome: n(t.outcome),
				...r > 1 ? { page: r } : {}
			} } })
		}), { filters: R } = L, z = p(() => i.map((e) => ({
			value: e,
			label: F(`box-office.status.recovery.${e}`)
		}))), B = p(() => [
			...P.payment === void 0 ? [{
				id: "payment",
				header: F("box-office.recoveries.payment")
			}] : [],
			{
				id: "subject",
				header: F("box-office.recoveries.subject")
			},
			{
				id: "operation",
				header: F("box-office.recoveries.operation")
			},
			{
				id: "outcome",
				header: F("box-office.recoveries.outcome")
			},
			{
				id: "actor",
				header: F("box-office.recoveries.actor")
			},
			{
				id: "created_at",
				header: F("box-office.recoveries.run_at")
			}
		]);
		return L.load(), (e, n) => {
			let i = T, p = u, E = s, P = l, V = c, H = d, U = f;
			return b.payment === void 0 || !C(L).forbidden.value ? (x(), g("div", D, [
				b.payment === void 0 ? h("", !0) : (x(), g("h2", O, S(C(F)("box-office.recoveries.title")), 1)),
				b.payment === void 0 && !C(L).forbidden.value ? (x(), m(P, {
					key: 1,
					state: C(R),
					role: "search",
					"aria-label": C(F)("box-office.recoveries.filters"),
					class: "grid items-start gap-3 sm:grid-cols-3",
					"data-testid": "box-office-filters",
					onSubmit: C(L).applyFilters
				}, {
					default: w(() => [y(p, {
						label: C(F)("box-office.recoveries.outcome"),
						name: "outcome"
					}, {
						default: w(() => [y(i, {
							modelValue: C(R).outcome,
							"onUpdate:modelValue": n[0] ||= (e) => C(R).outcome = e,
							items: C(z),
							blank: C(F)("box-office.any_outcome"),
							class: "w-full",
							"data-testid": "box-office-filter-outcome"
						}, null, 8, [
							"modelValue",
							"items",
							"blank"
						])]),
						_: 1
					}, 8, ["label"]), _("div", k, [y(E, {
						type: "submit",
						variant: "outline",
						icon: "i-lucide-search",
						label: C(F)("box-office.filter"),
						"data-testid": "box-office-filter"
					}, null, 8, ["label"]), y(E, {
						color: "neutral",
						variant: "ghost",
						icon: "i-lucide-x",
						label: C(F)("box-office.reset"),
						"data-testid": "box-office-reset",
						onClick: C(L).resetFilters
					}, null, 8, ["label", "onClick"])])]),
					_: 1
				}, 8, [
					"state",
					"aria-label",
					"onSubmit"
				])) : h("", !0),
				y(t, {
					loaded: C(L).loaded.value,
					failed: C(L).failed.value,
					forbidden: C(L).forbidden.value,
					total: C(L).total.value,
					page: C(L).page.value,
					"per-page": C(L).perPage,
					"failed-title": C(F)("box-office.recoveries.load_failed"),
					onRetry: C(L).load,
					onPage: C(L).goTo
				}, {
					default: w(() => [y(U, {
						data: C(L).rows.value,
						columns: C(B),
						caption: C(F)("box-office.recoveries.title"),
						class: "rounded-md border border-default",
						"data-testid": "box-office-recoveries-table"
					}, {
						empty: w(() => [y(V, {
							icon: "i-lucide-life-buoy",
							title: C(F)("box-office.recoveries.none"),
							variant: "naked",
							"data-testid": "box-office-no-recoveries"
						}, null, 8, ["title"])]),
						"payment-cell": w(({ row: e }) => [y(H, {
							to: C(o)(e.original.payment),
							class: "underline-offset-2 hover:underline",
							"data-testid": "box-office-payment-link"
						}, {
							default: w(() => [v(S(e.original.payment), 1)]),
							_: 2
						}, 1032, ["to"])]),
						"subject-cell": w(({ row: e }) => [_("span", A, [_("span", null, S(C(F)(`box-office.recoveries.subject_type.${e.original.subject_type}`, e.original.subject_type)), 1), _("span", j, S(e.original.subject_id), 1)])]),
						"operation-cell": w(({ row: e }) => [_("span", M, [_("span", null, S(e.original.operation), 1), e.original.evidence ? (x(), g("span", N, S(e.original.evidence), 1)) : h("", !0)])]),
						"outcome-cell": w(({ row: e }) => [y(a, {
							kind: "recovery",
							status: e.original.outcome
						}, null, 8, ["status"])]),
						"actor-cell": w(({ row: e }) => [v(S(e.original.actor), 1)]),
						"created_at-cell": w(({ row: e }) => [v(S(C(r)(e.original.created_at, C(I))), 1)]),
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
			])) : h("", !0);
		};
	}
});
export { P as t };
