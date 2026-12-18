import { n as e, r as t, t as n } from "./useBoxOfficeList-C4koGbwd.js";
import { _ as r, d as i, o as a, t as o, v as s } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as c, UDashboardNavbar as l, UDashboardPanel as u, UEmpty as d, UForm as f, UFormField as p, UInput as m, ULink as h, UTable as g } from "@refactor-circus/atrium/ui";
import { computed as _, createBlock as v, createCommentVNode as y, createElementBlock as b, createElementVNode as x, createTextVNode as S, createVNode as C, defineComponent as w, openBlock as T, toDisplayString as E, unref as D, withCtx as O } from "vue";
import { AtriumIntegrationScreen as k, AtriumSelect as A, useHead as j } from "@refactor-circus/atrium";
import { useI18n as M } from "vue-i18n";
// src/components/BoxOfficePayments.vue?vue&type=script&setup=true&lang.ts
var N = {
	class: "flex flex-col gap-4",
	"data-testid": "box-office-payments"
}, P = { class: "mt-field-label flex gap-2" }, F = /* @__PURE__ */ w({
	__name: "BoxOfficePayments",
	setup(l) {
		let { t: u, locale: w } = M(), k = e({
			filters: {
				status: "",
				payable_type: ""
			},
			syncQuery: !0,
			fetch: (e, t, r, i) => e.GET("/payments", { params: { query: {
				per_page: i,
				status: n(t.status),
				payable_type: n(t.payable_type),
				...r > 1 ? { page: r } : {}
			} } })
		}), { filters: j } = k, F = _(() => a.map((e) => ({
			value: e,
			label: u(`box-office.status.payment.${e}`)
		}))), I = _(() => [
			{
				id: "reference",
				header: u("box-office.payments.reference")
			},
			{
				id: "status",
				header: u("box-office.payments.status")
			},
			{
				id: "amount",
				header: u("box-office.payments.amount")
			},
			{
				id: "payable_type",
				header: u("box-office.payments.payable_type")
			},
			{
				id: "created_at",
				header: u("box-office.payments.created")
			}
		]);
		return k.load(), (e, n) => {
			let a = A, l = p, _ = m, M = c, L = f, R = d, z = h, B = g;
			return T(), b("div", N, [D(k).forbidden.value ? y("", !0) : (T(), v(L, {
				key: 0,
				state: D(j),
				role: "search",
				"aria-label": D(u)("box-office.payments.filters"),
				class: "grid items-start gap-3 sm:grid-cols-3",
				"data-testid": "box-office-filters",
				onSubmit: D(k).applyFilters
			}, {
				default: O(() => [
					C(l, {
						label: D(u)("box-office.payments.status"),
						name: "status"
					}, {
						default: O(() => [C(a, {
							modelValue: D(j).status,
							"onUpdate:modelValue": n[0] ||= (e) => D(j).status = e,
							items: D(F),
							blank: D(u)("box-office.any_status"),
							class: "w-full",
							"data-testid": "box-office-filter-status"
						}, null, 8, [
							"modelValue",
							"items",
							"blank"
						])]),
						_: 1
					}, 8, ["label"]),
					C(l, {
						label: D(u)("box-office.payments.payable_type"),
						name: "payable_type"
					}, {
						default: O(() => [C(_, {
							modelValue: D(j).payable_type,
							"onUpdate:modelValue": n[1] ||= (e) => D(j).payable_type = e,
							class: "w-full",
							"data-testid": "box-office-filter-payable-type"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, ["label"]),
					x("div", P, [C(M, {
						type: "submit",
						variant: "outline",
						icon: "i-lucide-search",
						label: D(u)("box-office.filter"),
						"data-testid": "box-office-filter"
					}, null, 8, ["label"]), C(M, {
						color: "neutral",
						variant: "ghost",
						icon: "i-lucide-x",
						label: D(u)("box-office.reset"),
						"data-testid": "box-office-reset",
						onClick: D(k).resetFilters
					}, null, 8, ["label", "onClick"])])
				]),
				_: 1
			}, 8, [
				"state",
				"aria-label",
				"onSubmit"
			])), C(t, {
				loaded: D(k).loaded.value,
				failed: D(k).failed.value,
				forbidden: D(k).forbidden.value,
				total: D(k).total.value,
				page: D(k).page.value,
				"per-page": D(k).perPage,
				"failed-title": D(u)("box-office.payments.load_failed"),
				onRetry: D(k).load,
				onPage: D(k).goTo
			}, {
				default: O(() => [C(B, {
					data: D(k).rows.value,
					columns: D(I),
					caption: D(u)("box-office.payments.title"),
					class: "rounded-md border border-default",
					"data-testid": "box-office-payments-table"
				}, {
					empty: O(() => [C(R, {
						icon: "i-lucide-credit-card",
						title: D(u)("box-office.payments.none"),
						variant: "naked",
						"data-testid": "box-office-no-payments"
					}, null, 8, ["title"])]),
					"reference-cell": O(({ row: e }) => [C(z, {
						to: D(s)(e.original.id),
						class: "underline-offset-2 hover:underline",
						"data-testid": "box-office-payment-link"
					}, {
						default: O(() => [S(E(e.original.merchant_reference || e.original.id), 1)]),
						_: 2
					}, 1032, ["to"])]),
					"status-cell": O(({ row: e }) => [C(o, {
						kind: "payment",
						status: e.original.status
					}, null, 8, ["status"])]),
					"amount-cell": O(({ row: e }) => [S(E(D(r)(e.original.amount, D(w))), 1)]),
					"payable_type-cell": O(({ row: e }) => [S(E(e.original.payable_type), 1)]),
					"created_at-cell": O(({ row: e }) => [S(E(D(i)(e.original.created_at, D(w))), 1)]),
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
			])]);
		};
	}
}), I = /* @__PURE__ */ w({
	__name: "index",
	setup(e) {
		let { t } = M();
		return j({ title: () => t("box-office.payments.title") }), (e, n) => {
			let r = l, i = k, a = u;
			return T(), v(a, null, {
				header: O(() => [C(r, { title: D(t)("box-office.payments.title") }, null, 8, ["title"])]),
				body: O(() => [C(i, { "screen-key": "box-office.payments" }, {
					default: O(() => [C(F)]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { I as default };
