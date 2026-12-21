import { d as e } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UAlert as t, UButton as n, UForm as r, UFormField as i, UInput as a, UModal as o } from "@refactor-circus/atrium/ui";
import { Fragment as s, computed as c, createBlock as l, createCommentVNode as u, createElementBlock as d, createElementVNode as f, createVNode as p, defineComponent as m, openBlock as h, reactive as g, renderList as _, toDisplayString as v, unref as y, watch as b, withCtx as x } from "vue";
import { useI18n as S } from "vue-i18n";
// src/components/BoxOfficeApprovalDialog.vue?vue&type=script&setup=true&lang.ts
var C = {
	key: 0,
	class: "flex flex-col gap-4",
	"data-testid": "box-office-approval"
}, w = {
	key: 0,
	class: "grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm",
	"data-testid": "box-office-approval-summary"
}, T = { class: "text-muted" }, E = {
	class: "text-sm",
	"data-testid": "box-office-approval-destination"
}, D = {
	class: "text-sm text-muted",
	"data-testid": "box-office-approval-expiry"
}, O = {
	role: "status",
	"aria-live": "polite",
	"data-testid": "box-office-approval-status"
}, k = {
	role: "alert",
	"data-testid": "box-office-approval-alert-region"
}, A = { class: "text-sm text-muted" }, j = { class: "flex flex-wrap gap-2" }, M = /* @__PURE__ */ m({
	__name: "BoxOfficeApprovalDialog",
	props: { write: {} },
	setup(m) {
		let M = m, { t: N, locale: P } = S(), F = g({ code: "" }), I = c(() => M.write.approval.value), L = c(() => I.value !== null), R = c(() => Object.entries(I.value?.summary ?? {})), z = c(() => {
			let e = I.value;
			return e ? e.destination ? N("box-office.approval.sent_to", { destination: e.destination }) : N("box-office.approval.by_method", { method: e.method ?? e.methods.join(", ") }) : "";
		});
		b(() => I.value?.id, () => {
			F.code = "";
		});
		function B(e) {
			e || M.write.cancel();
		}
		async function V() {
			F.code.trim() !== "" && await M.write.submit(F.code);
		}
		return (c, g) => {
			let b = t, S = a, M = i, H = n, U = r, W = o;
			return h(), l(W, {
				open: y(L),
				title: y(I)?.title ?? y(N)("box-office.approval.title"),
				description: y(N)("box-office.approval.description"),
				"onUpdate:open": B
			}, {
				body: x(() => [y(I) ? (h(), d("div", C, [
					y(R).length > 0 ? (h(), d("dl", w, [(h(!0), d(s, null, _(y(R), ([e, t]) => (h(), d(s, { key: e }, [f("dt", T, v(e), 1), f("dd", null, v(t), 1)], 64))), 128))])) : u("", !0),
					f("p", E, v(y(z)), 1),
					f("p", D, v(y(N)("box-office.approval.expires", { date: y(e)(y(I).expires_at, y(P)) })), 1),
					f("div", O, [m.write.resent.value ? (h(), l(b, {
						key: 0,
						color: "info",
						variant: "subtle",
						icon: "i-lucide-send",
						title: y(N)("box-office.approval.resent"),
						"data-testid": "box-office-approval-resent"
					}, null, 8, ["title"])) : u("", !0)]),
					f("div", k, [m.write.approvalAlert.value ? (h(), l(b, {
						key: 0,
						color: "error",
						variant: "subtle",
						icon: "i-lucide-circle-alert",
						title: m.write.approvalAlert.value,
						"data-testid": "box-office-approval-alert"
					}, null, 8, ["title"])) : u("", !0)]),
					p(U, {
						state: y(F),
						class: "flex flex-col gap-3",
						"data-testid": "box-office-approval-form",
						onSubmit: V
					}, {
						default: x(() => [
							f("p", A, v(y(N)("box-office.required_note")), 1),
							p(M, {
								label: y(N)("box-office.approval.code"),
								name: "code",
								required: ""
							}, {
								default: x(() => [p(S, {
									modelValue: y(F).code,
									"onUpdate:modelValue": g[0] ||= (e) => y(F).code = e,
									required: "",
									inputmode: "numeric",
									autocomplete: "one-time-code",
									class: "w-full",
									"data-testid": "box-office-approval-code"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label"]),
							f("div", j, [
								p(H, {
									type: "submit",
									icon: "i-lucide-check",
									label: y(N)("box-office.approval.approve"),
									loading: m.write.busy.value,
									"data-testid": "box-office-approval-approve"
								}, null, 8, ["label", "loading"]),
								p(H, {
									color: "neutral",
									variant: "outline",
									icon: "i-lucide-send",
									label: y(N)("box-office.approval.resend"),
									disabled: m.write.busy.value,
									"data-testid": "box-office-approval-resend",
									onClick: g[1] ||= (e) => m.write.resend()
								}, null, 8, ["label", "disabled"]),
								p(H, {
									color: "neutral",
									variant: "ghost",
									label: y(N)("box-office.approval.cancel"),
									"data-testid": "box-office-approval-cancel",
									onClick: g[2] ||= (e) => m.write.cancel()
								}, null, 8, ["label"])
							])
						]),
						_: 1
					}, 8, ["state"])
				])) : u("", !0)]),
				_: 1
			}, 8, [
				"open",
				"title",
				"description"
			]);
		};
	}
});
export { M as t };
