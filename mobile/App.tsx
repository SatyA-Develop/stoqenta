import { useEffect, useMemo, useRef, useState } from "react";
import {
  ActivityIndicator,
  Alert,
  Image,
  KeyboardAvoidingView,
  Linking,
  Modal,
  Platform,
  Pressable,
  RefreshControl,
  SafeAreaView,
  Share,
  ScrollView,
  StatusBar,
  StyleSheet,
  Text,
  TextInput,
  View,
  type TextInputProps,
} from "react-native";
import * as Application from "expo-application";
import * as Crypto from "expo-crypto";
import * as SecureStore from "expo-secure-store";
import * as Haptics from "expo-haptics";
import * as Notifications from "expo-notifications";
import * as WebBrowser from "expo-web-browser";
import * as AuthSession from "expo-auth-session";
import * as Google from "expo-auth-session/providers/google";
import { useAudioPlayer } from "expo-audio";
import {
  CameraView,
  useCameraPermissions,
  type BarcodeScanningResult,
} from "expo-camera";
import { AuthClient } from "./src/auth/authClient";
import { openLocalDatabase } from "./src/storage/database";
import { MovementRepository } from "./src/storage/movementRepository";
import type { LocalMovement, MovementType } from "./src/domain/movement";
import {
  isUsableHardwareBarcode,
  normalizeHardwareBarcode,
} from "./src/scanner/hardwareScanner";
import { languageLabels, t, type AppLanguage } from "./src/i18n";

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

WebBrowser.maybeCompleteAuthSession();

const growthUi = StyleSheet.create({
  panel: {
    padding: 22,
    borderRadius: 22,
    backgroundColor: "#071B3D",
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.08)",
  },
  kicker: {
    color: "#65E4C2",
    fontSize: 10,
    fontWeight: "900",
    letterSpacing: 1.4,
  },
  title: {
    color: "#fff",
    fontSize: 24,
    fontWeight: "900",
    letterSpacing: -0.6,
    marginTop: 8,
  },
  copy: { color: "#B8C7E4", lineHeight: 22, marginTop: 8 },
  cardGrid: { gap: 12, marginTop: 18 },
  featureCard: {
    padding: 17,
    borderRadius: 18,
    backgroundColor: "rgba(255,255,255,.08)",
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.1)",
  },
  featureIcon: { color: "#65E4C2", fontSize: 24, fontWeight: "900" },
  featureTitle: { color: "#fff", fontSize: 16, fontWeight: "900", marginTop: 8 },
  featureText: { color: "#C8D7F0", lineHeight: 20, marginTop: 6 },
  status: {
    alignSelf: "flex-start",
    marginTop: 12,
    paddingVertical: 7,
    paddingHorizontal: 10,
    borderRadius: 999,
    backgroundColor: "rgba(101,228,194,.12)",
    color: "#65E4C2",
    fontSize: 11,
    fontWeight: "900",
  },
  languageBox: {
    marginTop: 14,
    padding: 16,
    borderRadius: 18,
    backgroundColor: "#fff",
  },
  languageTitle: { color: "#07162F", fontWeight: "900", fontSize: 16 },
  languageText: { color: "#667085", lineHeight: 20, marginTop: 6 },
  languageRow: { flexDirection: "row", flexWrap: "wrap", gap: 8, marginTop: 12 },
  languageChip: {
    paddingVertical: 8,
    paddingHorizontal: 11,
    borderRadius: 999,
    backgroundColor: "#ECF4FF",
  },
  languageChipText: { color: "#2563EB", fontWeight: "900", fontSize: 12 },
});

const noticeUi = StyleSheet.create({
  card: {
    position: "absolute", zIndex: 50, top: Platform.OS === "ios" ? 58 : 18,
    left: 16, right: 16, flexDirection: "row", alignItems: "flex-start",
    borderRadius: 20, padding: 15, borderWidth: 1, shadowColor: "#07162F",
    shadowOpacity: 0.18, shadowRadius: 16, elevation: 10,
  },
  success: { backgroundColor: "#ECFDF7", borderColor: "#A7F3D0" },
  warning: { backgroundColor: "#FFF8E8", borderColor: "#F9D98A" },
  iconWrap: { width: 36, height: 36, borderRadius: 12, backgroundColor: "#07162F", alignItems: "center", justifyContent: "center", marginRight: 12 },
  icon: { color: "#FFFFFF", fontSize: 18, fontWeight: "900" },
  copy: { flex: 1, paddingTop: 1 },
  title: { color: "#07162F", fontSize: 14, fontWeight: "900" },
  text: { color: "#526079", fontSize: 12, lineHeight: 18, marginTop: 3 },
  sync: { color: "#1458D4", fontSize: 12, fontWeight: "900", marginTop: 8 },
  close: { paddingLeft: 10, paddingBottom: 10 },
  closeText: { color: "#526079", fontSize: 24, lineHeight: 24 },
});

const API = (
  process.env.EXPO_PUBLIC_STOQENTA_API_URL ??
  "https://stoqenta.com/wp-json/stoqenta/v1/"
).replace(/\/?$/, "/");
const GOOGLE_ANDROID_CLIENT_ID =
  "411924217898-kess832hj34lfib4e234126vdcgualg0.apps.googleusercontent.com";
// Google requires the reverse client-ID URI scheme for native Android OAuth
// callbacks. Without this explicit redirect URI, Chrome completes sign-in but
// cannot hand the result back to the installed Stoqenta app.
const GOOGLE_REDIRECT_SCHEME =
  "com.googleusercontent.apps.411924217898-kess832hj34lfib4e234126vdcgualg0";
type Screen = "loading" | "welcome" | "register" | "login" | "ready";
type Category = { id: number; name: string };
type Organization = { id: number; name: string; default_store_id: number; role_key?: string };
type CurrentUser = { id: number; organizations: Organization[]; mobile?: string };
type Store = { id: number; name: string };
type WorkspaceTab = "home" | "stock" | "business" | "reports" | "account";
type Customer = { id: number; name: string; phone?: string };
type Supplier = { id: number; name: string; phone?: string; gstin?: string };
type UdhariEntry = {
  id: number;
  customer_id: number;
  customer_name?: string;
  customer_phone?: string;
  customer_balance?: number | string;
  entry_type: "credit" | "payment";
  amount: number;
  due_date?: string;
  note?: string;
  created_at?: string;
  created_by_name?: string;
};
type Purchase = {
  id: number;
  supplier_id?: number;
  supplier_name?: string;
  supplier_phone?: string;
  bill_number?: string;
  amount: number;
  paid_amount: number;
  settled_amount?: number | string;
  due_date?: string;
  purchase_date?: string;
  created_by_name?: string;
};
type Product = {
  id: number;
  name: string;
  sku?: string;
  barcode?: string;
  unit?: string | undefined;
  minimum_stock: number;
};
type Balance = { product_id: number; quantity: number };
type Movement = {
  movement_uuid: string;
  product_id: number;
  product_name?: string;
  movement_type: string;
  quantity_delta: number;
  quantity_before: number;
  quantity_after: number;
  reason?: string;
  movement_date: string;
  created_by_name?: string;
};
type StaffMember = { user_id: number; user_login: string; display_name: string; role_key: "owner" | "manager" | "cashier"; status: "active" | "inactive"; default_store_id?: number };
type StaffPayment = { id: number; staff_user_id: number; staff_name?: string; payment_type: "advance" | "salary" | "other"; amount: number; payment_date: string; note?: string; recorded_by_name?: string };
type StockConfirmation = {
  product: string;
  quantity: number;
  movementType: "stock_in" | "stock_out";
  synced: boolean;
  barcodeLinked?: boolean;
  unit?: string | undefined;
};
type Subscription = {
  status: string;
  trial_ends_at: string;
  trial_days_remaining: number;
  grace_ends_at: string;
  grace_days: number;
  grace_days_remaining: number;
  access_allowed: boolean;
  notice: string;
  price: { formatted: string; interval: string };
  intro_payment_paid?: boolean;
  intro_payment_status?: string;
  intro_price?: { formatted: string; interval: string };
  plans?: {
    monthly?: { formatted: string; interval: string };
    yearly?: { formatted: string; effective_monthly?: string; interval: string; saving?: string };
  };
  gateway_configured: boolean;
  will_auto_renew: boolean;
};
type ScannedProduct = { id: number; name: string; unit?: string | undefined };
type SetupMode = "business" | "store" | null;
type AppNotice = { tone: "success" | "warning" | "info"; title: string; copy: string };
function SearchChoices({ label, query, onQuery, choices, selectedId, onSelect, placeholder, incomplete = false, onUseCustom }: { label: string; query: string; onQuery: (value: string) => void; choices: { id: number; name: string; detail?: string | undefined }[]; selectedId: number | null; onSelect: (id: number) => void; placeholder: string; incomplete?: boolean; onUseCustom?: (name: string) => void }) {
  const matches = choices.filter((item) => `${item.name} ${item.detail ?? ""}`.toLowerCase().includes(query.trim().toLowerCase()));
  const selected = choices.find((item) => Number(item.id) === selectedId);
  return <View><Field label={label} value={query} onChangeText={onQuery} placeholder={placeholder} />
    {selected && <Text style={workspaceUi.choiceSelected}>Selected: {selected.name}</Text>}
    {matches.slice(0, 6).map((item) => <Pressable key={String(item.id)} accessibilityRole="button" onPress={() => onSelect(Number(item.id))} style={[workspaceUi.choiceRow, selectedId === Number(item.id) && workspaceUi.choiceRowActive]}><Text style={workspaceUi.choiceName}>{item.name}</Text>{!!item.detail && <Text style={workspaceUi.choiceDetail}>{item.detail}</Text>}</Pressable>)}
    {matches.length > 6 && <Text style={workspaceUi.choiceHint}>Type more to narrow the list.</Text>}
    {query.trim() && !matches.length && <><Text style={workspaceUi.choiceHint}>{incomplete ? "Search may be incomplete." : "No match found."}</Text>{onUseCustom && <Pressable accessibilityRole="button" onPress={() => onUseCustom(query.trim())} style={workspaceUi.choiceRow}><Text style={workspaceUi.choiceName}>Use “{query.trim()}” as a new shop type</Text><Text style={workspaceUi.choiceDetail}>It will be saved for future Stoqenta users.</Text></Pressable>}</>}
  </View>;
}
const PRODUCT_UNITS = [
  { value: "unit", label: "Unit" },
  { value: "piece", label: "Piece" },
  { value: "packet", label: "Packet" },
  { value: "kg", label: "Kg" },
  { value: "g", label: "Gram" },
  { value: "liter", label: "Litre" },
  { value: "ml", label: "ML" },
  { value: "box", label: "Box" },
  { value: "carton", label: "Carton" },
  { value: "dozen", label: "Dozen" },
];
const unitLabel = (unit?: string) =>
  PRODUCT_UNITS.find((item) => item.value === unit)?.label ?? unit ?? "Unit";
const sanitizeDecimalInput = (value: string) => {
  const cleaned = value.replace(/[^0-9.]/g, "");
  const [whole = "", ...rest] = cleaned.split(".");
  return `${whole.slice(0, 6)}${rest.length ? `.${rest.join("").slice(0, 4)}` : ""}`;
};
const parsePositiveQuantity = (value: string | number) => {
  const parsed = Number(value);
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
};

export default function App() {
  const client = useMemo(() => new AuthClient(API), []),
    [screen, setScreen] = useState<Screen>("loading"),
    [busy, setBusy] = useState(false),
    [categories, setCategories] = useState<Category[]>([]),
    [categoryError, setCategoryError] = useState(false),
    [categoriesLoading, setCategoriesLoading] = useState(true),
    [registrationComplete, setRegistrationComplete] = useState(false),
    [otpOpen, setOtpOpen] = useState(false),
    [otpCode, setOtpCode] = useState(""),
    [developmentCode, setDevelopmentCode] = useState("");
  const [googleRequest, googleResponse, promptGoogle] =
    Google.useIdTokenAuthRequest({
      androidClientId: GOOGLE_ANDROID_CLIENT_ID,
      redirectUri: AuthSession.makeRedirectUri({
        scheme: GOOGLE_REDIRECT_SCHEME,
        path: "oauthredirect",
      }),
      selectAccount: true,
    });
  const [language, setLanguage] = useState<AppLanguage>("en");
  const [categoryQuery, setCategoryQuery] = useState("");
  const [form, setForm] = useState({
      owner_name: "",
      business_name: "",
      store_name: "",
      email: "",
      mobile: "",
      password: "",
      business_category_id: 0,
      business_category_other: "",
      country_code: "IN",
    }),
    [confirmPassword, setConfirmPassword] = useState(""),
    [showPasswords, setShowPasswords] = useState(false);
  const loadCategories = async () => {
    setCategoriesLoading(true);
    setCategoryError(false);
    try {
      const response = await fetch(API + "business-categories");
      if (!response.ok) throw new Error("Category request failed");
      const data = await response.json(),
        items = Array.isArray(data.items) ? data.items : [];
      if (!items.length) throw new Error("No categories available");
      setCategories(items);
    } catch {
      setCategories([]);
      setCategoryError(true);
    } finally {
      setCategoriesLoading(false);
    }
  };
  useEffect(() => {
    loadCategories();
    SecureStore.getItemAsync("stoqenta.language")
      .then((saved) => {
        if (saved === "en" || saved === "hi" || saved === "or") setLanguage(saved);
      })
      .catch(() => undefined);
    client
      .restoreDailySession()
      .then((restored) => setScreen(restored ? "ready" : "welcome"));
  }, []);
  useEffect(() => {
    const check = async () => {
      if (Platform.OS !== "android" && Platform.OS !== "ios") return;
      const response = await fetch(API + "releases");
      if (!response.ok) return;
      const releases = await response.json(),
        release = releases[Platform.OS];
      const installed = Number(Application.nativeBuildVersion ?? 0);
      if (
        !release?.available ||
        !release.url ||
        Number(release.build) <= installed
      )
        return;
      const actions = [
        ...(release.required ? [] : [{ text: "Later", style: "cancel" as const }]),
        {
          text: "Update now",
          onPress: () => {
            Linking.openURL(release.url).catch(() => undefined);
          },
        },
      ];
      Alert.alert(
        `Stoqenta ${release.version} is available`,
        `${release.notes || "Update for the latest improvements."}${release.required ? " This update is required before you can continue." : ""}`,
        actions,
      );
    };
    check().catch(() => undefined);
  }, []);
  useEffect(() => {
    if (screen !== "ready") return;
    const midnight = new Date();
    midnight.setHours(24, 0, 0, 0);
    const timer = setTimeout(
      () => {
        client.logout().finally(() => setScreen("welcome"));
      },
      Math.max(1000, midnight.getTime() - Date.now()),
    );
    return () => clearTimeout(timer);
  }, [screen, client]);
  const update = (key: string, value: string | number) =>
    setForm((current) => ({ ...current, [key]: value }));
  const selectLanguage = (next: AppLanguage) => {
    setLanguage(next);
    SecureStore.setItemAsync("stoqenta.language", next).catch(() => undefined);
  };
  const register = async () => {
    if (!categories.length || (!form.business_category_id && !form.business_category_other.trim())) {
      Alert.alert(
        "Choose a business category",
        "Connect to the Stoqenta server and load the business categories before registering.",
      );
      return;
    }
    if (form.password !== confirmPassword) {
      Alert.alert(
        "Passwords do not match",
        "Enter the same password in both password fields.",
      );
      return;
    }
    if (form.mobile.replace(/\D/g, "").length < 10) {
      Alert.alert("Shop-owner number needed", "Enter the business owner's WhatsApp/mobile number so the account contact can be managed safely.");
      return;
    }
    if (
      form.password.length < 10 ||
      !/[A-Za-z]/.test(form.password) ||
      !/[0-9]/.test(form.password)
    ) {
      Alert.alert(
        "Password is not strong enough",
        "Use at least 10 characters containing letters and numbers.",
      );
      return;
    }
    setBusy(true);
    try {
      const result = await client.requestEmailOtp(form.email);
      setDevelopmentCode(result.development_code ?? "");
      setOtpCode("");
      setOtpOpen(true);
    } catch (e) {
      Alert.alert(
        "Could not send code",
        e instanceof Error ? e.message : "Check the email and try again.",
      );
    } finally {
      setBusy(false);
    }
  };
  const verifyAndRegister = async () => {
    if (otpCode.length !== 6) return;
    setBusy(true);
    try {
      const token = await client.verifyEmailOtp(form.email, otpCode);
      await client.registerVerified(form, token);
      setOtpOpen(false);
      setRegistrationComplete(true);
    } catch (e) {
      Alert.alert(
        "Verification failed",
        e instanceof Error ? e.message : "Check the code and try again.",
      );
    } finally {
      setBusy(false);
    }
  };
  const login = async () => {
    setBusy(true);
    try {
      let deviceId = await SecureStore.getItemAsync("stoqenta.device_id");
      if (!deviceId) {
        deviceId = Crypto.randomUUID();
        await SecureStore.setItemAsync("stoqenta.device_id", deviceId);
      }
      await client.login(
        form.email,
        form.password,
        deviceId,
        "Stoqenta mobile",
      );
      setScreen("ready");
    } catch (e) {
      Alert.alert(
        "Login failed",
        e instanceof Error ? e.message : "Check your details.",
      );
    } finally {
      setBusy(false);
    }
  };
  const googleLogin = async () => {
    if (!googleRequest) {
      Alert.alert("Google sign-in is loading", "Please wait a moment and try again.");
      return;
    }
    try { await promptGoogle(); }
    catch { Alert.alert("Google sign-in could not open", "Please try again."); }
  };
  useEffect(() => {
    if (googleResponse?.type !== "success") return;
    const idToken = googleResponse.params.id_token;
    if (!idToken) {
      Alert.alert("Google sign-in failed", "Google did not return a secure sign-in token. Please try again.");
      return;
    }
    let cancelled = false;
    const finish = async () => {
      setBusy(true);
      try {
        let deviceId = await SecureStore.getItemAsync("stoqenta.device_id");
        if (!deviceId) { deviceId = Crypto.randomUUID(); await SecureStore.setItemAsync("stoqenta.device_id", deviceId); }
        await client.loginWithGoogle(idToken, deviceId, "Stoqenta mobile");
        if (!cancelled) setScreen("ready");
      } catch (e) {
        if (!cancelled) Alert.alert("Google sign-in failed", e instanceof Error ? e.message : "Please try again.");
      } finally { if (!cancelled) setBusy(false); }
    };
    finish();
    return () => { cancelled = true; };
  }, [googleResponse, client]);
  if (screen === "loading")
    return (
      <SafeAreaView style={s.page}>
        <View style={sessionUi.loading}>
          <Image
            source={require("./assets/stoqenta-icon.png")}
            style={s.logo}
          />
          <ActivityIndicator size="large" color="#2563EB" />
          <Text style={sessionUi.loadingText}>
            Opening your secure workspace…
          </Text>
        </View>
      </SafeAreaView>
    );
  if (screen === "welcome")
    return (
      <Welcome
        onRegister={() => setScreen("register")}
        onLogin={() => setScreen("login")}
        onStaffLogin={() => setScreen("login")}
        language={language}
        onLanguage={selectLanguage}
      />
    );
  if (screen === "ready")
    return (
      <Dashboard
        client={client}
        onLogout={async () => {
          await client.logout();
          setScreen("welcome");
        }}
        language={language}
        onLanguage={selectLanguage}
      />
    );
  return (
    <SafeAreaView style={s.page}>
      <KeyboardAvoidingView style={s.page} behavior={Platform.OS === "ios" ? "padding" : "height"} keyboardVerticalOffset={Platform.OS === "ios" ? 12 : 0}>
      <ScrollView
        style={s.formScroll}
        contentContainerStyle={s.formPage}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="on-drag"
        nestedScrollEnabled
      >
        <Pressable onPress={() => setScreen("welcome")}>
          <Text style={s.back}>{t(language, "back")}</Text>
        </Pressable>
        <Text style={s.kicker}>
          {screen === "register" ? "₹1 / 21-DAY INTRO" : "WELCOME BACK"}
        </Text>
        <Text style={s.formTitle}>
          {screen === "register"
            ? t(language, "createBusiness")
            : `${t(language, "login")} Stoqenta`}
        </Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Continue with Google"
          disabled={busy || !googleRequest}
          onPress={googleLogin}
          style={[s.googleButton, (busy || !googleRequest) && s.googleButtonDisabled]}
        >
          <Text style={s.googleButtonMark}>G</Text>
          <Text style={s.googleButtonText}>Continue with Google</Text>
        </Pressable>
        <Text style={s.googleDivider}>or use your email</Text>
        {screen === "login" && <Text style={s.passwordHint}>Owner: use email and password. Staff: use the User ID created by the owner and your own password.</Text>}
        {screen === "register" && (
          <>
            <Field
              label={t(language, "ownerName")}
              value={form.owner_name}
              onChangeText={(v) => update("owner_name", v)}
            />
            <Field
              label={t(language, "businessName")}
              value={form.business_name}
              onChangeText={(v) => update("business_name", v)}
            />
            <Field
              label={t(language, "storeName")}
              value={form.store_name}
              onChangeText={(v) => update("store_name", v)}
            />
          </>
        )}
        <Field
          label={screen === "login" ? "Email or staff User ID" : t(language, "email")}
          value={form.email}
          onChangeText={(v) => update("email", v)}
          keyboardType="email-address"
          autoCapitalize="none"
        />
        {screen === "register" && (
          <Field
              label={t(language, "ownerMobile")}
            value={form.mobile}
            onChangeText={(v) => update("mobile", v)}
            keyboardType="phone-pad"
          />
        )}
        <PasswordField
          label={t(language, "password")}
          value={form.password}
          onChangeText={(v) => update("password", v)}
          visible={showPasswords}
          onToggle={() => setShowPasswords((v) => !v)}
        />
        {screen === "register" && (
          <>
            <Text style={s.passwordHint}>
              At least 10 characters with letters and numbers
            </Text>
            <PasswordField
              label="Confirm password"
              value={confirmPassword}
              onChangeText={setConfirmPassword}
              visible={showPasswords}
              onToggle={() => setShowPasswords((v) => !v)}
            />
            <View>
              <Text style={s.label}>Business category</Text>
              {categoriesLoading ? (
                <View style={s.categoryStatus}>
                  <ActivityIndicator color="#2563EB" />
                  <Text style={s.categoryStatusText}>Loading categories…</Text>
                </View>
              ) : categoryError ? (
                <Pressable style={s.categoryError} onPress={loadCategories}>
                  <Text style={s.categoryErrorTitle}>
                    Categories could not be loaded
                  </Text>
                  <Text style={s.categoryRetry}>Tap to retry</Text>
                </Pressable>
              ) : (
                <SearchChoices label={t(language, "searchShopType")} query={categoryQuery} onQuery={(value) => { setCategoryQuery(value); update("business_category_id", 0); update("business_category_other", value); }} choices={categories} selectedId={Number(form.business_category_id)} onSelect={(id) => { update("business_category_id", id); update("business_category_other", ""); setCategoryQuery(categories.find((c) => Number(c.id) === id)?.name ?? ""); }} onUseCustom={(name) => { update("business_category_id", 0); update("business_category_other", name); setCategoryQuery(name); }} placeholder="Grocery, chicken shop, pharmacy…" />
              )}
              {categories.some((c) => Number(c.id) === Number(form.business_category_id) && c.name.toLowerCase() === "other") && <Field label={t(language, "otherShop")} value={form.business_category_other} onChangeText={(value) => update("business_category_other", value)} placeholder="Tell us about your shop" />}
            </View>
          </>
        )}
        <Button
          text={
            busy
              ? "Please wait…"
              : screen === "register"
                ? t(language, "verifyCreate")
                : t(language, "login")
          }
          onPress={screen === "register" ? register : login}
          disabled={busy || (screen === "register" && (!categories.length || (!form.business_category_id && !form.business_category_other.trim())))}
        />
        {busy && <ActivityIndicator color="#2563EB" />}
      </ScrollView>
      <EmailOtpModal
        visible={otpOpen}
        email={form.email}
        code={otpCode}
        developmentCode={developmentCode}
        busy={busy}
        onCode={(value) => setOtpCode(value.replace(/\D/g, "").slice(0, 6))}
        onVerify={verifyAndRegister}
        onClose={() => setOtpOpen(false)}
        onResend={register}
      />
      <RegistrationSuccess
        visible={registrationComplete}
        business={form.business_name}
        store={form.store_name}
        onContinue={() => {
          setRegistrationComplete(false);
          setScreen("login");
        }}
      />
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function EmailOtpModal({
  visible,
  email,
  code,
  developmentCode,
  busy,
  onCode,
  onVerify,
  onClose,
  onResend,
}: {
  visible: boolean;
  email: string;
  code: string;
  developmentCode: string;
  busy: boolean;
  onCode: (value: string) => void;
  onVerify: () => void;
  onClose: () => void;
  onResend: () => void;
}) {
  return (
    <Modal
      visible={visible}
      transparent
      animationType="slide"
      onRequestClose={onClose}
    >
      <View style={s.modalShade}>
        <ScrollView
          style={layoutUi.modalScroll}
          contentContainerStyle={s.modalCard}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
        >
          <View style={otp.icon}>
            <Text style={otp.iconText}>✉</Text>
          </View>
          <Text style={s.successKicker}>EMAIL VERIFICATION</Text>
          <Text style={s.successTitle}>Enter your 6-digit code</Text>
          <Text style={s.successCopy}>
            We created a code for <Text style={otp.email}>{email}</Text>. It
            expires in 10 minutes.
          </Text>
          {!!developmentCode && (
            <Pressable
              style={otp.devCode}
              onPress={() => onCode(developmentCode)}
            >
              <Text style={otp.devCodeLabel}>
                LOCAL TESTING CODE · TAP TO USE
              </Text>
              <Text style={otp.devCodeValue}>{developmentCode}</Text>
            </Pressable>
          )}
          <TextInput
            value={code}
            onChangeText={onCode}
            keyboardType="number-pad"
            maxLength={6}
            autoFocus
            style={otp.input}
            placeholder="000000"
            placeholderTextColor="#B8C1D1"
          />
          <Button
            text={busy ? "Verifying…" : "Verify and create business"}
            onPress={onVerify}
            disabled={busy || code.length !== 6}
          />
          <View style={otp.actions}>
            <Pressable onPress={onResend}>
              <Text style={s.categoryRetry}>Send a new code</Text>
            </Pressable>
            <Pressable onPress={onClose}>
              <Text style={otp.cancel}>Change email</Text>
            </Pressable>
          </View>
        </ScrollView>
      </View>
    </Modal>
  );
}

function RegistrationSuccess({
  visible,
  business,
  store,
  onContinue,
}: {
  visible: boolean;
  business: string;
  store: string;
  onContinue: () => void;
}) {
  return (
    <Modal
      visible={visible}
      transparent
      animationType="fade"
      statusBarTranslucent
      onRequestClose={onContinue}
    >
      <View style={s.successShade}>
        <ScrollView
          style={layoutUi.successScroll}
          contentContainerStyle={s.successCard}
        >
          <View style={s.successGlow} />
          <View style={s.successMark}>
            <Text style={s.successCheck}>✓</Text>
          </View>
          <Text style={s.successKicker}>WELCOME TO STOQENTA</Text>
          <Text style={s.successTitle}>Your business is ready.</Text>
          <Text style={s.successCopy}>
            Everything has been created automatically. You can sign in and begin
            managing inventory.
          </Text>
          <View style={s.successDetails}>
            <View style={s.successDetailRow}>
              <View style={s.successDetailIcon}>
                <Text style={s.successDetailSymbol}>B</Text>
              </View>
              <View>
                <Text style={s.successDetailLabel}>BUSINESS</Text>
                <Text style={s.successDetailValue}>{business}</Text>
              </View>
            </View>
            <View style={s.successDivider} />
            <View style={s.successDetailRow}>
              <View style={s.successDetailIcon}>
                <Text style={s.successDetailSymbol}>S</Text>
              </View>
              <View>
                <Text style={s.successDetailLabel}>FIRST STORE</Text>
                <Text style={s.successDetailValue}>{store}</Text>
              </View>
            </View>
          </View>
          <View style={s.trialBadge}>
            <Text style={s.trialDot}>●</Text>
            <Text style={s.trialText}>
              ₹1 for 21 days · then ₹499/month · 7-day notice
            </Text>
          </View>
          <Button text="Continue to login" onPress={onContinue} />
          <Text style={s.successFootnote}>
            Your account and inventory workspace are secured.
          </Text>
        </ScrollView>
      </View>
    </Modal>
  );
}

function StockSuccess({
  confirmation,
  onClose,
}: {
  confirmation: StockConfirmation | null;
  onClose: () => void;
}) {
  if (!confirmation) return null;
  const isIn = confirmation.movementType === "stock_in";
  return (
    <Modal
      visible
      transparent
      animationType="fade"
      statusBarTranslucent
      onRequestClose={onClose}
    >
      <View style={stockSuccess.shade}>
        <ScrollView
          style={layoutUi.successScroll}
          contentContainerStyle={stockSuccess.card}
        >
          <View
            style={[
              stockSuccess.orb,
              isIn ? stockSuccess.orbIn : stockSuccess.orbOut,
            ]}
          />
          <View
            style={[
              stockSuccess.mark,
              isIn ? stockSuccess.markIn : stockSuccess.markOut,
            ]}
          >
            <Text style={stockSuccess.check}>✓</Text>
          </View>
          <Text style={stockSuccess.kicker}>
            {confirmation.synced ? (isIn ? "STOCK RECEIVED" : "STOCK RELEASED") : "SAVED ON THIS PHONE"}
          </Text>
          <Text style={stockSuccess.title}>
            {confirmation.synced ? (isIn ? "Inventory updated" : "Stock out recorded") : "Waiting to sync"}
          </Text>
          <Text style={stockSuccess.copy}>
            {confirmation.synced
              ? "The movement was saved and your live inventory balance has been refreshed."
              : "This movement is safely saved on this phone. It will appear on other devices after sync completes."}
          </Text>
          <View style={stockSuccess.receipt}>
            <View style={stockSuccess.productRow}>
              <View style={stockSuccess.productIcon}>
                <Text style={stockSuccess.productIconText}>
                  {confirmation.product.slice(0, 1).toUpperCase()}
                </Text>
              </View>
              <View style={stockSuccess.productCopy}>
                <Text style={stockSuccess.label}>PRODUCT</Text>
                <Text style={stockSuccess.product}>{confirmation.product}</Text>
              </View>
            </View>
            <View style={stockSuccess.divider} />
            <View style={stockSuccess.stats}>
              <View>
                <Text style={stockSuccess.label}>MOVEMENT</Text>
                <Text
                  style={[
                    stockSuccess.value,
                    isIn ? stockSuccess.positive : stockSuccess.negative,
                  ]}
                >
                  {isIn ? "Stock In" : "Stock Out"}
                </Text>
              </View>
              <View>
                <Text style={stockSuccess.label}>QUANTITY</Text>
                <Text style={stockSuccess.quantity}>
                  {isIn ? "+" : "−"}
                  {confirmation.quantity} {unitLabel(confirmation.unit)}
                </Text>
              </View>
            </View>
            {confirmation.barcodeLinked && (
              <View style={stockSuccess.badge}>
                <Text style={stockSuccess.badgeText}>
                  ✓ Barcode linked to product
                </Text>
              </View>
            )}
          </View>
          <Button text="Done" onPress={onClose} />
          <Text style={stockSuccess.footnote}>
            {confirmation.synced ? "Synced securely with your Stoqenta workspace" : "Open Sync now when your connection is available"}
          </Text>
        </ScrollView>
      </View>
    </Modal>
  );
}

function Welcome({
  onRegister,
  onLogin,
  onStaffLogin,
  language,
  onLanguage,
}: {
  onRegister: () => void;
  onLogin: () => void;
  onStaffLogin: () => void;
  language: AppLanguage;
  onLanguage: (language: AppLanguage) => void;
}) {
  return (
    <SafeAreaView style={s.page}>
      <View style={s.hero}>
        <Image source={require("./assets/stoqenta-icon.png")} style={s.logo} />
        <Text style={s.brand}>Stoqenta</Text>
        <Text style={s.title}>Know what your store needs next.</Text>
        <Text style={s.copy}>
          Premium inventory intelligence for your phone, tablet, and desktop.
        </Text>
        <LanguagePicker language={language} onChange={onLanguage} compact />
        <Button text={t(language, "registerBusiness")} onPress={onRegister} />
        <Pressable onPress={onLogin}>
          <Text style={s.link}>{t(language, "alreadyAccount")}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel="Staff login" onPress={onStaffLogin}>
          <Text style={s.link}>Staff login — use your User ID</Text>
        </Pressable>
      </View>
    </SafeAreaView>
  );
}

function LanguagePicker({
  language,
  onChange,
  compact = false,
}: {
  language: AppLanguage;
  onChange: (language: AppLanguage) => void;
  compact?: boolean;
}) {
  return (
    <View style={[workspaceUi.languagePicker, compact && workspaceUi.languagePickerCompact]}>
      <Text style={workspaceUi.languagePickerTitle}>{t(language, "chooseLanguage")}</Text>
      <View style={workspaceUi.languagePickerRow}>
        {(Object.keys(languageLabels) as AppLanguage[]).map((code) => (
          <Pressable
            key={code}
            accessibilityRole="button"
            accessibilityLabel={`${t(language, "language")}: ${languageLabels[code]}`}
            accessibilityState={{ selected: language === code }}
            onPress={() => onChange(code)}
            style={[workspaceUi.languageChip, language === code && workspaceUi.languageChipActive]}
          >
            <Text style={[workspaceUi.languageChipText, language === code && workspaceUi.languageChipTextActive]}>{languageLabels[code]}</Text>
          </Pressable>
        ))}
      </View>
      {!compact && <Text style={workspaceUi.languagePickerHint}>{t(language, "languageHelp")}</Text>}
    </View>
  );
}

function WorkspaceSetup({
  client,
  mode,
  organization,
  onCreated,
  onLogout,
}: {
  client: AuthClient;
  mode: Exclude<SetupMode, null>;
  organization: Organization | null;
  onCreated: () => void;
  onLogout: () => void;
}) {
  const [name, setName] = useState(""),
    [storeName, setStoreName] = useState("Main Store"),
    [categories, setCategories] = useState<Category[]>([]),
    [category, setCategory] = useState<number | null>(null),
    [busy, setBusy] = useState(false);
  const [categoryQuery, setCategoryQuery] = useState("");
  const [categoryOther, setCategoryOther] = useState("");
  const [ownerMobile, setOwnerMobile] = useState("");
  useEffect(() => {
    if (mode === "business")
      fetch(API + "business-categories")
        .then((r) => r.json())
        .then((data) => {
          const items = Array.isArray(data.items) ? data.items : [];
          setCategories(items);
        })
        .catch(() => undefined);
  }, [mode]);
  const create = async () => {
    if (
      !storeName.trim() ||
      (mode === "business" && (!name.trim() || (!category && !categoryOther.trim())))
    )
      return;
    if (mode === "business" && ownerMobile.replace(/\D/g, "").length < 10) {
      Alert.alert("Shop-owner number needed", "Enter a valid mobile or WhatsApp number for the business owner.");
      return;
    }
    setBusy(true);
    try {
      if (mode === "business")
        await client.authenticated("me/contact", {
          method: "POST",
          body: JSON.stringify({ mobile: ownerMobile.trim() }),
        });
      if (mode === "business")
        await client.authenticated("organizations", {
          method: "POST",
          body: JSON.stringify({
            name: name.trim(),
            store_name: storeName.trim(),
            business_category_id: category,
            business_category_other: categoryOther,
            country_code: "IN",
            currency_code: "INR",
            timezone: "Asia/Kolkata",
          }),
        });
      else if (organization)
        await client.authenticated(`organizations/${organization.id}/stores`, {
          method: "POST",
          body: JSON.stringify({ name: storeName.trim(), code: "MAIN" }),
        });
      onCreated();
    } catch (e) {
      Alert.alert(
        "Could not create store",
        e instanceof Error ? e.message : "Please retry.",
      );
    } finally {
      setBusy(false);
    }
  };
  return (
    <SafeAreaView style={s.page}>
      <ScrollView
        contentContainerStyle={setupUi.page}
        keyboardShouldPersistTaps="handled"
      >
        <Image source={require("./assets/stoqenta-icon.png")} style={s.logo} />
        <Text style={setupUi.kicker}>ONE-MINUTE SETUP</Text>
        <Text style={setupUi.title}>
          {mode === "business"
            ? "Create your business and store"
            : "Create your first store"}
        </Text>
        <Text style={setupUi.copy}>
          {mode === "business"
            ? "Your login is ready. Add these details once and Stoqenta will open your inventory workspace."
            : `${organization?.name ?? "Your business"} has no store yet. Create one now to start managing stock.`}
        </Text>
        {mode === "business" && (
          <>
            <Field
              label="Business name"
              value={name}
              onChangeText={setName}
              autoFocus
            />
            <Text style={s.label}>Business category</Text>
            <SearchChoices label="Search shop type" query={categoryQuery} onQuery={(value) => { setCategoryQuery(value); setCategory(null); setCategoryOther(value); }} choices={categories} selectedId={category} onSelect={(id) => { setCategory(id); setCategoryOther(""); setCategoryQuery(categories.find((item) => Number(item.id) === id)?.name ?? ""); }} onUseCustom={(name) => { setCategory(null); setCategoryOther(name); setCategoryQuery(name); }} placeholder="Grocery, chicken shop, pharmacy…" />
            {categories.some((item) => Number(item.id) === category && item.name.toLowerCase() === "other") && <Field label="What kind of shop? (optional)" value={categoryOther} onChangeText={setCategoryOther} />}
            <Field label="Shop-owner mobile / WhatsApp" value={ownerMobile} onChangeText={setOwnerMobile} keyboardType="phone-pad" />
          </>
        )}
        <Field
          label="Store name"
          value={storeName}
          onChangeText={setStoreName}
          autoFocus={mode === "store"}
        />
        <Button
          text={busy ? "Creating your store…" : "Create store and continue →"}
          onPress={create}
          disabled={
            busy ||
            !storeName.trim() ||
            (mode === "business" && (!name.trim() || (!category && !categoryOther.trim())))
          }
        />
        <Text style={setupUi.note}>
          Your ₹1 / 21-day intro starts when the business is created.
        </Text>
        <Pressable onPress={onLogout}>
          <Text style={s.logout}>Use a different login</Text>
        </Pressable>
      </ScrollView>
    </SafeAreaView>
  );
}

function Dashboard({
  client,
  onLogout,
  language,
  onLanguage,
}: {
  client: AuthClient;
  onLogout: () => void;
  language: AppLanguage;
  onLanguage: (language: AppLanguage) => void;
}) {
  const scanPlayer = useAudioPlayer(
    "https://actions.google.com/sounds/v1/alarms/beep_short.ogg",
  );
  const [loading, setLoading] = useState(true),
    [products, setProducts] = useState<Product[]>([]),
    [balances, setBalances] = useState<Balance[]>([]),
    [movements, setMovements] = useState<Movement[]>([]),
    [org, setOrg] = useState<Organization | null>(null),
    [store, setStore] = useState<Store | null>(null),
    [subscription, setSubscription] = useState<Subscription | null>(null),
    [billingBusy, setBillingBusy] = useState(false),
    [billingCycle, setBillingCycle] = useState<"monthly" | "yearly">("monthly"),
    [selected, setSelected] = useState<number | null>(null),
    [type, setType] = useState<"stock_in" | "stock_out">("stock_in"),
    [quantity, setQuantity] = useState("1"),
    [guide, setGuide] = useState(0),
    [scannerOpen, setScannerOpen] = useState(false),
    [newBarcode, setNewBarcode] = useState(""),
    [newProductName, setNewProductName] = useState(""),
    [newSku, setNewSku] = useState(""),
    [newUnit, setNewUnit] = useState("unit"),
    [creatingProduct, setCreatingProduct] = useState(false),
    [linkProductId, setLinkProductId] = useState<number | null>(null),
    [pendingScanQuantity, setPendingScanQuantity] = useState("1"),
    [stockConfirmation, setStockConfirmation] =
      useState<StockConfirmation | null>(null);
  const [workspaceTab, setWorkspaceTab] = useState<WorkspaceTab>("home");
  const [stores, setStores] = useState<Store[]>([]);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [suppliers, setSuppliers] = useState<Supplier[]>([]);
  const [udhari, setUdhari] = useState<UdhariEntry[]>([]);
  const [purchases, setPurchases] = useState<Purchase[]>([]);
  const [udhariOpen, setUdhariOpen] = useState(false);
  const [purchaseOpen, setPurchaseOpen] = useState(false);
  const [purchaseSettlementId, setPurchaseSettlementId] = useState<number | null>(null);
  const [settlementAmount, setSettlementAmount] = useState("");
  const [settlementDate, setSettlementDate] = useState("");
  const [settlementNote, setSettlementNote] = useState("");
  const [businessBusy, setBusinessBusy] = useState(false);
  const [creditCustomerId, setCreditCustomerId] = useState<number | null>(null);
  const [customerSearch, setCustomerSearch] = useState("");
  const [remoteCustomerMatches, setRemoteCustomerMatches] = useState<Customer[] | null>(null);
  const [customerSearchComplete, setCustomerSearchComplete] = useState(false);
  const [purchaseSupplierId, setPurchaseSupplierId] = useState<number | null>(null);
  const [supplierSearch, setSupplierSearch] = useState("");
  const [businessFeed, setBusinessFeed] = useState<"given" | "received" | "purchase">("given");
  const [businessSearch, setBusinessSearch] = useState("");
  const [customerLedgerId, setCustomerLedgerId] = useState<number | null>(null);
  const [supplierLedgerId, setSupplierLedgerId] = useState<number | null>(null);
  const [staff, setStaff] = useState<StaffMember[]>([]);
  const [staffOpen, setStaffOpen] = useState(false);
  const [staffForm, setStaffForm] = useState({ display_name: "", username: "", password: "", designation: "", role_key: "cashier" as "manager" | "cashier" });
  const [staffPayments, setStaffPayments] = useState<StaffPayment[]>([]);
  const [staffPaymentOpen, setStaffPaymentOpen] = useState(false);
  const [staffPaymentForm, setStaffPaymentForm] = useState({ staff_user_id: 0, payment_type: "advance" as "advance" | "salary" | "other", amount: "", payment_date: "", note: "" });
  const [staffPaymentSearch, setStaffPaymentSearch] = useState("");
  useEffect(() => {
    let cancelled = false;
    setRemoteCustomerMatches(null);
    setCustomerSearchComplete(false);
    const query = customerSearch.trim();
    if (!org || query.length < 2 || creditCustomerId) return;
    const timer = setTimeout(() => {
      client.authenticated<{ items: Customer[]; search_applied?: boolean }>(`organizations/${org.id}/customers?search=${encodeURIComponent(query)}`)
        .then((result) => { if (!cancelled && result.search_applied) { setRemoteCustomerMatches(result.items ?? []); setCustomerSearchComplete((result.items ?? []).length < 200); } })
        .catch(() => undefined);
    }, 300);
    return () => { cancelled = true; clearTimeout(timer); };
  }, [customerSearch, creditCustomerId, org?.id, client]);
  const [creditForm, setCreditForm] = useState({
    customer_name: "", customer_phone: "", amount: "", due_date: "", note: "", entry_type: "credit" as "credit" | "payment",
  });
  const [purchaseForm, setPurchaseForm] = useState({
    supplier_name: "", supplier_phone: "", amount: "", paid_amount: "", bill_number: "", due_date: "", note: "",
  });
  const [ledgerType, setLedgerType] = useState<
      "all" | "stock_in" | "stock_out"
    >("all"),
    [ledgerProduct, setLedgerProduct] = useState<number | null>(null);
  const [ledgerSearch, setLedgerSearch] = useState("");
  const [activeOperation, setActiveOperation] = useState<
    "stock_in" | "stock_out" | null
  >(null);
  const [setupMode, setSetupMode] = useState<SetupMode>(null);
  const [userId, setUserId] = useState(0);
  const [pendingSync, setPendingSync] = useState(0);
  const [notice, setNotice] = useState<AppNotice | null>(null);
  const [ownerPhone, setOwnerPhone] = useState("");
  const [productSearch, setProductSearch] = useState("");
  const [manualName, setManualName] = useState("");
  const [manualSku, setManualSku] = useState("");
  const [manualUnit, setManualUnit] = useState("unit");
  const [manualOpeningQuantity, setManualOpeningQuantity] = useState("1");
  const [manualMinimumStock, setManualMinimumStock] = useState("0");
  const [manualBusy, setManualBusy] = useState(false);
  const movementRepository = useRef<MovementRepository | null>(null);
  const lastSyncError = useRef("");
  useEffect(() => {
    if (!notice || notice.tone === "warning") return;
    const timer = setTimeout(() => setNotice(null), 4200);
    return () => clearTimeout(timer);
  }, [notice]);
  const load = async () => {
    setLoading(true);
    try {
      const me = await client.authenticated<CurrentUser>(
        "me",
      ),
        organization = me.organizations[0];
      setUserId(Number(me.id));
      setOwnerPhone(me.mobile ?? "");
      if (!organization) {
        setOrg(null);
        setStore(null);
        setSetupMode("business");
        return;
      }
      setOrg(organization);
      const stores = await client.authenticated<{ items: Store[] }>(
          `organizations/${organization.id}/stores`,
        ),
        activeStore = stores.items[0];
      setStores(stores.items);
      if (!activeStore) {
        setStore(null);
        setSetupMode("store");
        return;
      }
      setSetupMode(null);
      const [p, b, m, billing] = await Promise.all([
        client.authenticated<{ items: Product[] }>(
          `organizations/${organization.id}/products?per_page=100`,
        ),
        client.authenticated<{ items: Balance[] }>(
          `organizations/${organization.id}/inventory?store_id=${activeStore.id}`,
        ),
        client.authenticated<{ items: Movement[] }>(
          `organizations/${organization.id}/stock-movements?store_id=${activeStore.id}&per_page=100`,
        ),
        client.authenticated<Subscription>(
          `organizations/${organization.id}/subscription`,
        ),
      ]);
      setStore(activeStore);
      const normalizedProducts = p.items.map((product) => ({ ...product, id: Number(product.id) }));
      setProducts(normalizedProducts);
      const queued = movementRepository.current
        ? await movementRepository.current.pending(organization.id, activeStore.id, 500)
        : [];
      const pendingByProduct = queued.reduce<Record<number, number>>((totals, item) => {
        totals[item.productId] = (totals[item.productId] ?? 0) + item.quantityDelta;
        return totals;
      }, {});
      const known = new Set(b.items.map((item) => Number(item.product_id)));
      setBalances([
        ...b.items.map((item) => ({
          ...item,
          quantity: Number(item.quantity) + (pendingByProduct[Number(item.product_id)] ?? 0),
        })),
        ...Object.entries(pendingByProduct)
          .filter(([productId]) => !known.has(Number(productId)))
          .map(([productId, quantity]) => ({ product_id: Number(productId), quantity })),
      ]);
      setPendingSync(queued.length);
      setMovements(m.items);
      setSubscription(billing);
      const businessData = await Promise.allSettled([
        client.authenticated<{ items: Customer[] }>(`organizations/${organization.id}/customers`),
        client.authenticated<{ items: Supplier[] }>(`organizations/${organization.id}/suppliers`),
        client.authenticated<{ items: UdhariEntry[] }>(`organizations/${organization.id}/udhari?store_id=${activeStore.id}`),
        client.authenticated<{ items: Purchase[] }>(`organizations/${organization.id}/purchases?store_id=${activeStore.id}`),
      ] as const);
      setCustomers(businessData[0].status === "fulfilled" ? businessData[0].value.items ?? [] : []);
      setSuppliers(businessData[1].status === "fulfilled" ? businessData[1].value.items ?? [] : []);
      setUdhari(businessData[2].status === "fulfilled" ? businessData[2].value.items ?? [] : []);
      setPurchases(businessData[3].status === "fulfilled" ? businessData[3].value.items ?? [] : []);
      if (organization.role_key === "owner") {
        client.authenticated<{ items: StaffMember[] }>(`organizations/${organization.id}/members`)
          .then((result) => setStaff(result.items ?? []))
          .catch(() => setStaff([]));
      } else setStaff([]);
      client.authenticated<{ items: StaffPayment[] }>(`organizations/${organization.id}/staff-payments`)
        .then((result) => setStaffPayments(result.items ?? []))
        .catch(() => setStaffPayments([]));
      if (businessData.some((result) => result.status === "rejected")) setNotice({ tone: "warning", title: "Business records unavailable", copy: "Stock is available, but some customer or purchase records could not be loaded. Check your connection and permissions." });
    } catch (e) {
      setNotice({
        tone: "warning",
        title: "Working from this phone",
        copy: "The internet is unavailable. You can keep scanning; saved changes will sync automatically.",
      });
    } finally {
      setLoading(false);
    }
  };
  const saveStaff = async () => {
    if (!org || org.role_key !== "owner") return;
    if (!/[a-z]/i.test(staffForm.username) || staffForm.username.trim().length < 3 || staffForm.password.length < 8) {
      Alert.alert("Add a valid staff login", "Use a unique User ID with at least one letter, and a password with at least 8 characters.");
      return;
    }
    setBusinessBusy(true);
    try {
      const created = await client.authenticated<StaffMember>(`organizations/${org.id}/members`, { method: "POST", body: JSON.stringify({ ...staffForm, username: staffForm.username.trim(), display_name: staffForm.display_name.trim() || staffForm.username.trim(), default_store_id: store?.id }) });
      setStaff((current) => [...current, created]);
      setStaffForm({ display_name: "", username: "", password: "", designation: "", role_key: "cashier" });
      setStaffOpen(false);
      setNotice({ tone: "success", title: "Staff login created", copy: `${created.display_name} can now sign in using their username and password. Their future records will show their name.` });
    } catch (e) {
      Alert.alert("Could not create staff login", e instanceof Error ? e.message : "Please try another username.");
    } finally { setBusinessBusy(false); }
  };
  const saveStaffPayment = async () => {
    if (!org || !store) return;
    const amount = parsePositiveQuantity(staffPaymentForm.amount);
    if (!amount) { Alert.alert("Enter an amount", "Enter the salary, advance, or other amount received."); return; }
    if (org.role_key === "owner" && !staffPaymentForm.staff_user_id) { Alert.alert("Choose a staff member", "Select the person who received this payment."); return; }
    setBusinessBusy(true);
    try {
      await client.authenticated(`organizations/${org.id}/staff-payments`, { method: "POST", body: JSON.stringify({ ...staffPaymentForm, staff_user_id: org.role_key === "owner" ? staffPaymentForm.staff_user_id || userId : userId, store_id: store.id, amount, payment_date: staffPaymentForm.payment_date || undefined, note: staffPaymentForm.note || undefined }) });
      setStaffPaymentForm({ staff_user_id: 0, payment_type: "advance", amount: "", payment_date: "", note: "" });
      setStaffPaymentSearch("");
      setStaffPaymentOpen(false);
      setNotice({ tone: "success", title: "Staff payment saved", copy: "The payment is dated today unless you selected another date." });
      await load();
    } catch (e) { Alert.alert("Could not save staff payment", e instanceof Error ? e.message : "Please try again."); }
    finally { setBusinessBusy(false); }
  };
  const openBilling = async () => {
    if (!org || !subscription) return;
    if (!subscription.gateway_configured) {
      Alert.alert(
        "Razorpay setup pending",
        "Stoqenta has one feature plan: ₹1 for the first 21 days, then ₹499/month or ₹4,999/year, with a 7-day payment notice period. Secure checkout will be enabled after Razorpay credentials are configured.",
      );
      return;
    }
    setBillingBusy(true);
    try {
      const checkout = await client.authenticated<{ checkout_url: string }>(
        `organizations/${org.id}/subscription/checkout`,
        { method: "POST", body: JSON.stringify({ billing_cycle: billingCycle }) },
      );
      if (!checkout.checkout_url)
        throw new Error("Checkout link is not available.");
      await Linking.openURL(checkout.checkout_url);
    } catch (e) {
      Alert.alert(
        "Could not open billing",
        e instanceof Error ? e.message : "Please retry.",
      );
    } finally {
      setBillingBusy(false);
    }
  };
  const saveUdhari = async () => {
    if (!org || !store) return;
    const selectedCustomer = creditCustomerId
      ? (remoteCustomerMatches ?? customers).find((customer) => Number(customer.id) === creditCustomerId)
      : null;
    if (!creditCustomerId && customers.length >= 200 && !customerSearchComplete) {
      Alert.alert("Search is incomplete", "Connect to the updated server and search the customer before creating a new record.");
      return;
    }
    if (!creditCustomerId && (remoteCustomerMatches ?? customers).some((customer) => customer.name.trim().toLowerCase() === creditForm.customer_name.trim().toLowerCase())) {
      Alert.alert("Choose the existing customer", "A customer with this name already exists. Select them from the search results to keep their history together.");
      return;
    }
    const amount = parsePositiveQuantity(creditForm.amount);
    if ((!creditCustomerId && !creditForm.customer_name.trim()) || !amount || (creditForm.entry_type === "payment" && !creditCustomerId)) {
      Alert.alert("Choose customer and amount", "Select an existing customer for a payment, or enter a name for new credit. An amount is required.");
      return;
    }
    if (creditForm.entry_type === "credit" && ((!creditCustomerId && !creditForm.customer_phone.trim()) || (creditCustomerId && !selectedCustomer?.phone?.trim()))) {
      Alert.alert("Add the customer's WhatsApp number", "Ask for the customer's WhatsApp number when recording Udhari. Stoqenta will open a ready-to-send reminder after you save.");
      return;
    }
    setBusinessBusy(true);
    try {
      const created = await client.authenticated<UdhariEntry>(`organizations/${org.id}/udhari`, {
        method: "POST",
        body: JSON.stringify({ store_id: store.id, ...creditForm, customer_id: creditCustomerId || undefined, customer_name: creditCustomerId ? undefined : creditForm.customer_name, customer_phone: creditCustomerId ? undefined : creditForm.customer_phone, amount, due_date: creditForm.due_date || undefined, note: creditForm.note || undefined }),
      });
      setUdhariOpen(false);
      setCreditCustomerId(null);
      setCustomerSearch("");
      setCreditForm({ customer_name: "", customer_phone: "", amount: "", due_date: "", note: "", entry_type: "credit" });
      await load();
      if (created.entry_type === "credit" && created.customer_phone?.trim()) {
        setNotice({ tone: "success", title: "Udhari saved", copy: "Choose WhatsApp to open a ready-to-send reminder for the customer." });
        Alert.alert(
          "Choose messaging app?",
          "Choose WhatsApp or Messages, select the customer, then review and tap Send yourself. Stoqenta cannot send a message automatically.",
          [
            { text: "Not now", style: "cancel" },
            { text: "Choose app", onPress: () => { void shareUdhariReminder(created); } },
          ],
        );
      } else {
        setNotice({ tone: "success", title: "Udhari saved", copy: "The entry is available across your signed-in devices." });
      }
    } catch (error) {
      Alert.alert("Could not save udhari", error instanceof Error ? error.message : "Please try again.");
    } finally { setBusinessBusy(false); }
  };
  const saveOwnerPhone = async () => {
    const digits = ownerPhone.replace(/\D/g, "");
    if (digits.length < 10 || digits.length > 15) {
      Alert.alert("Shop-owner number needed", "Enter a valid 10–15 digit mobile number.");
      return;
    }
    setBusinessBusy(true);
    try {
      await client.authenticated<{ mobile: string }>("me/contact", { method: "PATCH", body: JSON.stringify({ mobile: ownerPhone.trim() }) });
      setNotice({ tone: "success", title: "Shop-owner number saved", copy: "It is private to this business account and is never sent automatically to customers." });
    } catch (error) {
      Alert.alert("Could not save number", error instanceof Error ? error.message : "Please try again.");
    } finally { setBusinessBusy(false); }
  };
  const shareUdhariReminder = async (entry: UdhariEntry) => {
    const raw = (entry.customer_phone || "").trim();
    const digits = raw.replace(/\D/g, "");
    const phone = digits.length === 10 ? `91${digits}` : digits;
    if (!/^\d{11,15}$/.test(phone) || (!raw.startsWith("+") && digits.length !== 10 && !(digits.length === 12 && digits.startsWith("91")))) {
      Alert.alert("Customer phone needed", "Add a valid customer phone number, including the country code for numbers outside India.");
      return;
    }
    if (entry.customer_balance == null || !Number.isFinite(Number(entry.customer_balance))) {
      Alert.alert("Balance unavailable", "Refresh after the server update before preparing a reminder. This avoids sending an incomplete balance.");
      return;
    }
    const balance = Number(entry.customer_balance);
    if (balance <= 0) { Alert.alert("No balance due", "This customer has no outstanding amount in this store."); return; }
    const ownerDigits = ownerPhone.replace(/\D/g, "");
    const ownerContact = ownerDigits.length >= 10 && ownerDigits.length <= 15 ? ` For help, contact the shop owner on ${ownerPhone.trim()}.` : "";
    const text = `Hello ${entry.customer_name || "Customer"}, your outstanding balance at ${store?.name || org?.name || "our store"} is ₹${balance.toFixed(2)}.${ownerContact} Thank you.`;
    try {
      // Android's share sheet never sends automatically. The shop owner chooses
      // WhatsApp (or Messages) and then explicitly chooses the customer.
      await Share.share({ title: "Udhari reminder", message: text });
    } catch {
      Alert.alert("Could not open sharing", "Please make sure WhatsApp or another messaging app is installed, then try again.");
    }
  };
  const confirmUdhariDraft = (entry: UdhariEntry) => {
    Alert.alert(
      "Prepare a reminder?",
      "Choose WhatsApp or Messages in the next screen, select the customer, then review and tap Send yourself. Stoqenta cannot send it automatically.",
      [
        { text: "Cancel", style: "cancel" },
        { text: "Choose app", onPress: () => { void shareUdhariReminder(entry); } },
      ],
    );
  };
  const savePurchase = async () => {
    if (!org || !store) return;
    const amount = parsePositiveQuantity(purchaseForm.amount);
    if (!amount) { Alert.alert("Add purchase amount", "Enter an amount greater than zero."); return; }
    setBusinessBusy(true);
    try {
      let supplierId: number | undefined = purchaseSupplierId ?? undefined;
      if (!supplierId && purchaseForm.supplier_name.trim()) {
        const supplier = await client.authenticated<Supplier>(`organizations/${org.id}/suppliers`, {
          method: "POST", body: JSON.stringify({ name: purchaseForm.supplier_name.trim(), phone: purchaseForm.supplier_phone.trim() || undefined }),
        });
        supplierId = supplier.id;
      }
      await client.authenticated(`organizations/${org.id}/purchases`, {
        method: "POST",
        body: JSON.stringify({ store_id: store.id, supplier_id: supplierId, amount, paid_amount: Number(purchaseForm.paid_amount) || 0, bill_number: purchaseForm.bill_number || undefined, due_date: purchaseForm.due_date || undefined, note: purchaseForm.note || undefined }),
      });
      setPurchaseOpen(false);
      setPurchaseSupplierId(null);
      setSupplierSearch("");
      setPurchaseForm({ supplier_name: "", supplier_phone: "", amount: "", paid_amount: "", bill_number: "", due_date: "", note: "" });
      setNotice({ tone: "success", title: "Purchase saved", copy: "Supplier purchase and outstanding amount are now available on every signed-in device." });
      await load();
    } catch (error) {
      Alert.alert("Could not save purchase", error instanceof Error ? error.message : "Please try again.");
    } finally { setBusinessBusy(false); }
  };
  const savePurchaseSettlement = async () => {
    if (!org || !purchaseSettlementId) return;
    const amount = parsePositiveQuantity(settlementAmount);
    if (!amount) { Alert.alert("Enter payment amount", "Enter the amount paid to this dealer."); return; }
    setBusinessBusy(true);
    try {
      await client.authenticated(`organizations/${org.id}/purchases/${purchaseSettlementId}/payments`, { method: "POST", body: JSON.stringify({ amount, payment_date: settlementDate || undefined, note: settlementNote || undefined }) });
      setPurchaseSettlementId(null); setSettlementAmount(""); setSettlementDate(""); setSettlementNote("");
      setNotice({ tone: "success", title: "Dealer payment saved", copy: "The outstanding balance and dated payment history have been updated." });
      await load();
    } catch (e) { Alert.alert("Could not settle dealer credit", e instanceof Error ? e.message : "Please try again."); }
    finally { setBusinessBusy(false); }
  };
  useEffect(() => {
    openLocalDatabase()
      .then((database) => {
        movementRepository.current = new MovementRepository(database);
      })
      .finally(load);
  }, []);
  useEffect(() => {
    SecureStore.getItemAsync("stoqenta.guide_complete").then((value) => {
      if (!value) setGuide(1);
    });
  }, []);
  const movementApiType = (movementType: MovementType) =>
    movementType === "STOCK_RECEIVED" ? "stock_in" : "stock_out";
  const syncOne = async (movement: LocalMovement) => {
    const repository = movementRepository.current;
    if (!repository) return false;
    try {
      lastSyncError.current = "";
      await repository.transition(movement.movementId, movement.syncStatus, "SYNCING");
      await client.authenticated(`organizations/${movement.organizationId}/stock-movements`, {
        method: "POST",
        headers: { "Idempotency-Key": movement.movementId },
        body: JSON.stringify({
          store_id: movement.storeId,
          product_id: movement.productId,
          movement_type: movementApiType(movement.movementType),
          quantity: Math.abs(movement.quantityDelta),
          allow_shortage: !!movement.shortageOverride,
          reason: movement.shortageOverride
            ? "Recorded from the mobile offline-safe queue with an approved shortage override."
            : "Recorded from the mobile offline-safe queue",
        }),
      });
      await repository.transition(movement.movementId, "SYNCING", "SYNCED");
      return true;
    } catch (error) {
      const detail = error instanceof Error ? error.message : "sync_failed";
      lastSyncError.current = detail;
      await repository.transition(
        movement.movementId,
        "SYNCING",
        "PENDING",
        detail,
      ).catch(() => undefined);
      return false;
    }
  };
  const refreshPendingCount = async () => {
    if (!org || !store || !movementRepository.current) return;
    setPendingSync((await movementRepository.current.pending(org.id, store.id, 500)).length);
  };
  const saveMovementLocalFirst = async (productId: number, units: number, movement: "stock_in" | "stock_out", shortageOverride = false) => {
    if (!org || !store || !movementRepository.current) return false;
    let deviceId = await SecureStore.getItemAsync("stoqenta.device_id");
    if (!deviceId) {
      deviceId = Crypto.randomUUID();
      await SecureStore.setItemAsync("stoqenta.device_id", deviceId);
    }
    const local = await movementRepository.current.append({
      movementId: Crypto.randomUUID(), deviceId, organizationId: org.id, storeId: store.id,
      userId, productId, variantId: 0, sessionId: null,
      movementType: movement === "stock_in" ? "STOCK_RECEIVED" : "SALE_STOCK_OUT",
      quantityDelta: movement === "stock_in" ? units : -units, shortageOverride, reversesMovementId: null,
    });
    setBalances((current) => {
      const existing = current.find((item) => Number(item.product_id) === productId);
      return existing
        ? current.map((item) => Number(item.product_id) === productId ? { ...item, quantity: Number(item.quantity) + local.quantityDelta } : item)
        : [...current, { product_id: productId, quantity: local.quantityDelta }];
    });
    const synced = await syncOne(local);
    await refreshPendingCount();
    return synced;
  };
  const availableForProduct = async (productId: number) => {
    const localBalance = balances.find((item) => Number(item.product_id) === productId);
    const local = localBalance ? Number(localBalance.quantity) : Number.NaN;
    if (!org || !store) return Number.isFinite(local) ? local : 0;
    try {
      const latest = await client.authenticated<{ items: Balance[] }>(`organizations/${org.id}/inventory?store_id=${store.id}`);
      const current = latest.items.find((item) => Number(item.product_id) === productId);
      const remote = current ? Number(current.quantity) : Number.NaN;
      if (!Number.isFinite(local)) return Number.isFinite(remote) ? remote : 0;
      if (!Number.isFinite(remote)) return local;
      // Local state includes queued movements from this device.  Use the
      // lower value so a stale server response can never bypass the
      // insufficient-stock confirmation.
      return Math.min(local, remote);
    } catch {
      return Number.isFinite(local) ? local : 0;
    }
  };
  const flushPending = async () => {
    if (!org || !store || !movementRepository.current) return;
    const queued = await movementRepository.current.pending(org.id, store.id, 100);
    let completed = 0;
    for (const movement of queued) {
      if (!(await syncOne(movement))) break;
      completed += 1;
    }
    await refreshPendingCount();
    if (completed > 0) {
      setNotice({ tone: "success", title: "Everything is synced", copy: `${completed} saved stock update(s) were uploaded securely.` });
      await load();
    }
  };
  useEffect(() => {
    if (!org || !store) return;
    refreshPendingCount().catch(() => undefined);
    const timer = setInterval(() => flushPending().catch(() => undefined), 12000);
    return () => clearInterval(timer);
  }, [org?.id, store?.id]);
  const record = async (shortageOverride = false) => {
    // Product ID 0 is valid for legacy/local catalogue records.  Treat only
    // null as "no product selected" so the shortage confirmation still opens.
    if (!org || !store || selected == null) return;
    let started = false;
    try {
      const units = parsePositiveQuantity(quantity),
        product = products.find((item) => item.id === selected);
      if (!units) throw new Error("Enter a quantity greater than zero. Decimal values like 0.5 are allowed.");
      const available = await availableForProduct(selected);
      if (type === "stock_out" && !shortageOverride && units > available) {
        const shortage = units - Math.max(available, 0);
        Alert.alert(
          `Only ${available} ${unitLabel(product?.unit)} in stock`,
          `You are trying to stock out ${units}. ${shortage} ${unitLabel(product?.unit)} will be recorded as a shortage. Do you want to continue?`,
          [
            { text: "Stop", style: "cancel" },
            { text: "Proceed", style: "destructive", onPress: () => setTimeout(() => { void record(true); }, 120) },
          ],
        );
        return;
      }
      setLoading(true);
      started = true;
      const synced = await saveMovementLocalFirst(selected, units, type, shortageOverride);
      setStockConfirmation({
        product: product?.name ?? "Product",
        quantity: units,
        movementType: type,
        synced,
        unit: product?.unit,
      });
      setNotice(synced
        ? { tone: "success", title: shortageOverride ? "Shortage recorded" : "Stock updated", copy: shortageOverride ? "The shortage and the person who approved it are saved for the owner." : "Saved to your global Stoqenta workspace." }
        : { tone: "warning", title: "Saved on this phone", copy: lastSyncError.current ? `Not uploaded yet: ${lastSyncError.current}` : "Keep scanning. This update will sync automatically when the connection is available." });
    } catch (e) {
      const detail = e instanceof Error ? e.message : "Please retry.";
      setNotice({ tone: "warning", title: "Saved workflow needs attention", copy: detail });
      if (shortageOverride) Alert.alert("Shortage was not saved", detail);
    } finally {
      if (started) setLoading(false);
    }
  };
  const handleBarcode = async (
    result: BarcodeScanningResult,
    scanQuantity: number,
  ): Promise<ScannedProduct | null> => {
    if (!org || !store) return null;
    const cached = products.find((item) => item.barcode === result.data);
    if (cached) {
      setSelected(Number(cached.id));
      await scanPlayer.seekTo(0).catch(() => undefined);
      scanPlayer.play();
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(() => undefined);
      return { id: Number(cached.id), name: cached.name, unit: cached.unit };
    }
    try {
      const product = await client.authenticated<Product>(
        `organizations/${org.id}/products/barcode/${encodeURIComponent(result.data)}`,
      );
      setSelected(Number(product.id));
      await scanPlayer.seekTo(0).catch(() => undefined);
      scanPlayer.play();
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(
        () => undefined,
      );
      return { id: Number(product.id), name: product.name, unit: product.unit };
    } catch (e) {
      if (e instanceof Error && e.message === "Product not found.") {
        setScannerOpen(false);
        setPendingScanQuantity(String(scanQuantity));
        setNewBarcode(result.data);
        setNewProductName("");
        setNewSku("");
        setNewUnit("unit");
        setLinkProductId(null);
      } else {
        setScannerOpen(false);
        setNotice({
          tone: "warning",
          title: "Barcode lookup is offline",
          copy: "Existing products saved on this phone still work. Connect once before creating this new barcode.",
        });
      }
      return null;
    }
  };
  const updateScannedStock = async (product: ScannedProduct, units: number, shortageOverride = false) => {
    if (!org || !store) return false;
    try {
      const available = await availableForProduct(product.id);
      if (type === "stock_out" && !shortageOverride && units > available) {
        const shortage = units - Math.max(available, 0);
        Alert.alert(
          `Only ${available} ${unitLabel(product.unit)} in stock`,
          `This scan would stock out ${units}. ${shortage} ${unitLabel(product.unit)} will be recorded as a shortage.`,
          [
            { text: "Stop", style: "cancel" },
            { text: "Proceed", style: "destructive", onPress: () => setTimeout(() => { void updateScannedStock(product, units, true); }, 120) },
          ],
        );
        return false;
      }
      const synced = await saveMovementLocalFirst(product.id, units, type, shortageOverride);
      setNotice(
        synced
          ? { tone: "success", title: shortageOverride ? "Shortage recorded" : "Scan saved", copy: shortageOverride ? "The shortage and approval are saved for the owner." : `${units} unit${units === 1 ? "" : "s"} updated globally. Keep scanning.` }
          : { tone: "warning", title: "Scan saved on this phone", copy: lastSyncError.current ? `Not uploaded yet: ${lastSyncError.current}` : `${units} ${unitLabel(product.unit)} recorded. It will sync automatically when internet returns.` },
      );
      return true;
    } catch (e) {
      setNotice({ tone: "warning", title: "Could not save this scan", copy: e instanceof Error ? e.message : "Please scan again." });
      return false;
    }
  };
  const createScannedProduct = async () => {
    if (
      !org ||
      !store ||
      !newBarcode ||
      !newProductName.trim() ||
      !parsePositiveQuantity(pendingScanQuantity)
    )
      return;
    setCreatingProduct(true);
    try {
      let product: Product;
      const linked = !!linkProductId,
        units = parsePositiveQuantity(pendingScanQuantity);
      if (linkProductId) {
        product = products.find((item) => item.id === linkProductId)!;
        await client.authenticated(
          `organizations/${org.id}/products/${linkProductId}/barcodes`,
          {
            method: "POST",
            body: JSON.stringify({
              barcode: newBarcode,
              barcode_type: "camera",
            }),
          },
        );
      } else
        product = await client.authenticated<Product>(
          `organizations/${org.id}/products`,
          {
            method: "POST",
            body: JSON.stringify({
              name: newProductName.trim(),
              sku: newSku.trim() || undefined,
              barcode: newBarcode,
              barcode_type: "camera",
              unit: newUnit,
              minimum_stock: 0,
              reorder_level: 0,
              reorder_quantity: 0,
            }),
          },
        );
      await client.authenticated(`organizations/${org.id}/stock-movements`, {
        method: "POST",
        headers: { "Idempotency-Key": Crypto.randomUUID() },
        body: JSON.stringify({
          store_id: store.id,
          product_id: Number(product.id),
          movement_type: type,
          quantity: units,
        }),
      });
      await scanPlayer.seekTo(0).catch(() => undefined);
      scanPlayer.play();
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(
        () => undefined,
      );
      setNewBarcode("");
      setNewProductName("");
      setNewSku("");
      setNewUnit("unit");
      setLinkProductId(null);
      await load();
      setSelected(Number(product.id));
      setStockConfirmation({
        product: product.name,
        quantity: units,
        movementType: type,
        synced: true,
        barcodeLinked: linked,
        unit: product.unit,
      });
    } catch (e) {
      setNotice({
        tone: "warning",
        title: "Could not create this product",
        copy: e instanceof Error ? e.message : "Please reconnect and try again. Existing products can still be stocked and sold offline.",
      });
    } finally {
      setCreatingProduct(false);
    }
  };
  const createManualProduct = async () => {
    if (!org || !store || !manualName.trim()) return;
    const opening = parsePositiveQuantity(manualOpeningQuantity);
    if (!opening) {
      setNotice({ tone: "warning", title: "Quantity needed", copy: "Enter the opening stock quantity. Use decimals like 0.5 for kg/litre items." });
      return;
    }
    setManualBusy(true);
    try {
      const product = await client.authenticated<Product>(
        `organizations/${org.id}/products`,
        {
          method: "POST",
          body: JSON.stringify({
            name: manualName.trim(),
            sku: manualSku.trim() || undefined,
            unit: manualUnit,
            minimum_stock: Number(manualMinimumStock) || 0,
            reorder_level: 0,
            reorder_quantity: 0,
          }),
        },
      );
      const synced = await saveMovementLocalFirst(Number(product.id), opening, "stock_in");
      setManualName("");
      setManualSku("");
      setManualUnit("unit");
      setManualOpeningQuantity("1");
      setManualMinimumStock("0");
      setProductSearch("");
      await load();
      setSelected(Number(product.id));
      setType("stock_in");
      setStockConfirmation({
        product: product.name,
        quantity: opening,
        movementType: "stock_in",
        synced,
        unit: product.unit,
      });
      setNotice(synced
        ? { tone: "success", title: "Manual product added", copy: `${opening} ${unitLabel(product.unit)} added without barcode.` }
        : { tone: "warning", title: "Manual product added locally", copy: lastSyncError.current ? `Not uploaded yet: ${lastSyncError.current}` : "Opening stock will sync when internet returns." });
    } catch (e) {
      setNotice({ tone: "warning", title: "Manual product needs internet once", copy: e instanceof Error ? e.message : "Connect once to create a new product globally." });
    } finally {
      setManualBusy(false);
    }
  };
  const total = balances.reduce((sum, b) => sum + Number(b.quantity), 0),
    totalIn = movements.reduce(
      (sum, m) =>
        sum + (Number(m.quantity_delta) > 0 ? Number(m.quantity_delta) : 0),
      0,
    ),
    totalOut = movements.reduce(
      (sum, m) =>
        sum +
        (Number(m.quantity_delta) < 0 ? Math.abs(Number(m.quantity_delta)) : 0),
      0,
    ),
    byId = new Map(
      balances.map((b) => [Number(b.product_id), Number(b.quantity)]),
    ),
    risk = products.filter(
      (p) => (byId.get(p.id) ?? 0) <= Number(p.minimum_stock),
    ).length,
    suggestions = newProductName.trim().length
      ? products
          .filter((p) =>
            p.name.toLowerCase().includes(newProductName.trim().toLowerCase()),
          )
          .slice(0, 5)
      : [],
    filteredProducts = productSearch.trim().length
      ? products.filter((p) =>
          `${p.name} ${p.sku ?? ""} ${p.barcode ?? ""}`
            .toLowerCase()
            .includes(productSearch.trim().toLowerCase()),
        )
      : products,
    daily = Array.from(
      movements
        .reduce((days, m) => {
          const date = m.movement_date.slice(0, 10),
            entry = days.get(date) ?? { date, stockIn: 0, stockOut: 0 };
          if (Number(m.quantity_delta) > 0)
            entry.stockIn += Number(m.quantity_delta);
          else entry.stockOut += Math.abs(Number(m.quantity_delta));
          days.set(date, entry);
          return days;
        }, new Map<string, { date: string; stockIn: number; stockOut: number }>())
        .values(),
    ).slice(0, 7);
  const soldByProduct = movements.reduce((map, m) => {
      if (Number(m.quantity_delta) < 0)
        map.set(
          Number(m.product_id),
          (map.get(Number(m.product_id)) ?? 0) +
            Math.abs(Number(m.quantity_delta)),
        );
      return map;
    }, new Map<number, number>()),
    rankedProducts = products
      .map((product) => ({
        product,
        sold: soldByProduct.get(product.id) ?? 0,
        stock: byId.get(product.id) ?? 0,
      }))
      .sort((a, b) => b.sold - a.sold),
    sellingProducts = rankedProducts.filter((item) => item.sold > 0),
    bestSeller = sellingProducts[0],
    averageSales = sellingProducts.length
      ? sellingProducts.reduce((sum, item) => sum + item.sold, 0) /
        sellingProducts.length
      : 0,
    aiNotices = rankedProducts
      .flatMap((item, index) => {
        if (item.stock < 0)
          return [
            {
              tone: "urgent",
              title: `Check the opening stock for ${item.product.name}`,
              copy: `${Math.abs(item.stock)} more unit(s) were sold than recorded. The sale was saved; add the missed stock or perform a physical count to reconcile it.`,
            },
          ];
        if (item.stock === 0)
          return [
            {
              tone: "urgent",
              title: `Restock ${item.product.name}`,
              copy:
                item.sold > 0
                  ? `No stock remains. ${item.sold} units were removed in the latest activity.`
                  : "No stock remains. This product has no Stock Out history yet.",
            },
          ];
        if (
          item.stock <=
          Math.max(Number(item.product.minimum_stock), item.sold * 0.35)
        )
          return [
            {
              tone: "warning",
              title: `${item.product.name} is running low`,
              copy: `${item.stock} units remain. ${item.sold} units were recently removed.`,
            },
          ];
        if (index === 0 && item.sold > 0)
          return [
            {
              tone: "good",
              title: `${item.product.name} moves out fastest`,
              copy: `${item.sold} units were removed in the latest activity window.`,
            },
          ];
        if (item.sold >= averageSales && item.sold > 0)
          return [
            {
              tone: "info",
              title: `${item.product.name} has average movement`,
              copy: `${item.sold} units removed compared with the ${averageSales.toFixed(1)}-unit product average.`,
            },
          ];
        return [];
      })
      .slice(0, 5);
  const urgentAdvice = aiNotices.find(
    (notice) => notice.tone === "urgent" || notice.tone === "warning",
  );
  const filteredMovements = movements.filter(
    (movement) =>
      (ledgerType === "all" ||
        (ledgerType === "stock_in"
          ? Number(movement.quantity_delta) > 0
          : Number(movement.quantity_delta) < 0)) &&
      (ledgerProduct === null || Number(movement.product_id) === ledgerProduct),
  );
  useEffect(() => {
    if (!urgentAdvice) return;
    const send = async () => {
      const date = new Date().toISOString().slice(0, 10),
        key = `stoqenta.notice.${date}.${urgentAdvice.title}`,
        sent = await SecureStore.getItemAsync(key);
      if (sent) return;
      const permission = await Notifications.requestPermissionsAsync();
      if (permission.status !== "granted") return;
      await Notifications.scheduleNotificationAsync({
        content: {
          title: "Stoqenta inventory advice",
          body: `${urgentAdvice.title}. ${urgentAdvice.copy}`,
          data: { screen: "inventory-advisor" },
        },
        trigger: null,
      });
      await SecureStore.setItemAsync(key, "1");
    };
    send().catch(() => undefined);
  }, [urgentAdvice?.title, urgentAdvice?.copy]);
  useEffect(() => {
    if (loading || !org || !store) return;
    const scheduleMorningBrief = async () => {
      const permission = await Notifications.requestPermissionsAsync();
      if (permission.status !== "granted") return;
      const channelId = "morning-stock-v2";
      await Notifications.setNotificationChannelAsync(channelId, {
        name: "Morning stock brief",
        importance: Notifications.AndroidImportance.HIGH,
      });
      const storageKey = `stoqenta.morning_notification.${org.id}.${store.id}`,
        previousId = await SecureStore.getItemAsync(storageKey);
      if (previousId)
        await Notifications.cancelScheduledNotificationAsync(previousId).catch(
          () => undefined,
        );
      const latest = daily[0],
        top = bestSeller
          ? `${bestSeller.product.name} leads Stock Out with ${bestSeller.sold} units.`
          : "No Stock Out leader yet.",
        body = `${total.toFixed(0)} units available across ${products.length} products. ${risk} ${risk === 1 ? "product needs" : "products need"} restocking. ${latest ? `Latest activity: ${latest.stockIn} received, ${latest.stockOut} removed. ` : ""}${top}`,
        identifier = await Notifications.scheduleNotificationAsync({
          content: {
            title: "Good morning — your Stoqenta stock brief",
            body,
            data: { screen: "inventory-dashboard" },
          },
          trigger: {
            type: Notifications.SchedulableTriggerInputTypes.DAILY,
            hour: 8,
            minute: 0,
            channelId,
          },
        });
      await SecureStore.setItemAsync(storageKey, identifier);
    };
    scheduleMorningBrief().catch(() => undefined);
  }, [
    loading,
    org?.id,
    store?.id,
    total,
    products.length,
    risk,
    totalIn,
    totalOut,
    bestSeller?.product.name,
    bestSeller?.sold,
  ]);
  if (setupMode) {
    return (
      <WorkspaceSetup
        client={client}
        mode={setupMode}
        organization={org}
        onCreated={load}
        onLogout={onLogout}
      />
    );
  }
  if (subscription && !subscription.access_allowed) {
    const introRequired = subscription.status === "intro_payment_required" || !subscription.intro_payment_paid;
    const yearly = billingCycle === "yearly";
    return (
      <SafeAreaView style={s.page}>
        <View style={[s.dashboard, { justifyContent: "center", flexGrow: 1 }]}>
          <View style={billingUi.card}>
            <Text style={billingUi.kicker}>{introRequired ? "₹1 INTRO REQUIRED" : "SUBSCRIPTION REQUIRED"}</Text>
            <Text style={billingUi.title}>{introRequired ? "Start your 21-day trial" : "Continue with Stoqenta"}</Text>
            <Text style={billingUi.text}>{subscription.notice || (introRequired ? "Pay ₹1 once to unlock stock, purchases, Udhari and every business feature for 21 days." : "Your intro is complete. Choose a plan to resume inventory updates.")}</Text>
            <Text style={[billingUi.priceValue, { marginTop: 18 }]}>{introRequired ? "₹1 / 21 days" : yearly ? "₹4,999 / year" : "₹499 / month"}</Text>
            <Pressable style={billingUi.button} onPress={() => void openBilling()} disabled={billingBusy}>
              <Text style={billingUi.buttonText}>{billingBusy ? "Opening Razorpay…" : introRequired ? "Pay ₹1 & start trial" : yearly ? "Pay ₹4,999 yearly" : "Pay ₹499 monthly"}</Text>
            </Pressable>
            <Pressable onPress={onLogout}><Text style={s.logout}>Log out</Text></Pressable>
          </View>
        </View>
      </SafeAreaView>
    );
  }
  const selectedCustomerLedger = customers.find((customer) => Number(customer.id) === customerLedgerId) ?? null;
  const selectedSupplierLedger = suppliers.find((supplier) => Number(supplier.id) === supplierLedgerId) ?? null;
  const customerLedgerEntries = selectedCustomerLedger ? udhari.filter((entry) => Number(entry.customer_id) === Number(selectedCustomerLedger.id)) : [];
  const customerLedgerBalance = customerLedgerEntries.reduce((total, entry) => total + (entry.entry_type === "payment" ? -Number(entry.amount) : Number(entry.amount)), 0);
  const supplierLedgerEntries = selectedSupplierLedger ? purchases.filter((entry) => Number(entry.supplier_id) === Number(selectedSupplierLedger.id)) : [];
  const outstandingPurchase = (entry: Purchase) => Math.max(0, Number(entry.amount) - Number(entry.settled_amount ?? entry.paid_amount ?? 0));
  const supplierLedgerBalance = supplierLedgerEntries.reduce((total, entry) => total + outstandingPurchase(entry), 0);
  return (
    <SafeAreaView style={s.page}>
      <StockSuccess
        confirmation={stockConfirmation}
        onClose={() => setStockConfirmation(null)}
      />
      {notice && (
        <View style={[noticeUi.card, notice.tone === "warning" ? noticeUi.warning : noticeUi.success]}>
          <View style={noticeUi.iconWrap}>
            <Text style={noticeUi.icon}>{notice.tone === "warning" ? "!" : "✓"}</Text>
          </View>
          <View style={noticeUi.copy}>
            <Text style={noticeUi.title}>{notice.title}</Text>
            <Text style={noticeUi.text}>{notice.copy}</Text>
            {pendingSync > 0 && (
              <Pressable onPress={() => flushPending().catch(() => undefined)}>
                <Text style={noticeUi.sync}>Sync now · {pendingSync} waiting</Text>
              </Pressable>
            )}
          </View>
          <Pressable style={noticeUi.close} onPress={() => setNotice(null)}>
            <Text style={noticeUi.closeText}>×</Text>
          </Pressable>
        </View>
      )}
      <ScrollView
        refreshControl={
          <RefreshControl refreshing={loading} onRefresh={load} />
        }
        contentContainerStyle={s.dashboard}
      >
        <View style={s.topbar}>
          <View>
            <Text style={s.kicker}>INVENTORY WORKSPACE</Text>
            <Text style={s.business}>{org?.name ?? "Your store"}</Text>
            <Text style={s.store}>{store?.name ?? "Loading…"}</Text>
          </View>
          <Pressable style={s.help} onPress={() => setGuide(1)}>
            <Text style={s.helpText}>?</Text>
          </Pressable>
        </View>
        {workspaceTab === "account" && subscription && (
          <View style={billingUi.card}>
            <View style={billingUi.row}>
              <View style={billingUi.copy}>
                <Text style={billingUi.kicker}>
                  {subscription.status === "active"
                    ? "SUBSCRIPTION ACTIVE"
                    : subscription.status === "grace_period"
                      ? "PAYMENT NOTICE"
                      : subscription.status === "payment_required"
                        ? "PAYMENT REQUIRED"
                        : "₹1 / 21-DAY INTRO"}
                </Text>
                <Text style={billingUi.title}>
                  {subscription.status === "active"
                    ? "Your plan renews automatically"
                    : subscription.status === "grace_period"
                      ? `${subscription.grace_days_remaining} days to complete payment`
                      : subscription.status === "payment_required"
                        ? "Inventory updates are paused"
                        : `${subscription.trial_days_remaining} intro day(s) remaining`}
                </Text>
                <Text style={billingUi.text}>
                  {subscription.notice ||
                    `${subscription.price.formatted}/month or ₹4,999/year after ${new Date(subscription.trial_ends_at).toLocaleDateString("en-IN", { day: "numeric", month: "short", year: "numeric" })}. Payments are securely handled by Razorpay.`}
                </Text>
              </View>
              <View style={billingUi.price}>
                <Text style={billingUi.priceValue}>
                  {billingCycle === "yearly" ? "₹4,999" : subscription.price.formatted}
                </Text>
                <Text style={billingUi.priceUnit}>
                  {billingCycle === "yearly" ? "/ year" : "/ month"}
                </Text>
                <Text style={billingUi.yearlyPrice}>
                  {billingCycle === "yearly" ? "₹417/month effective" : "₹4,999/year"}
                </Text>
              </View>
            </View>
            {(subscription.status !== "active" && !(subscription.status === "trialing" && !subscription.intro_payment_paid)) && (
              <View style={billingUi.cycleRow}>
                <Pressable
                  style={[billingUi.cycleButton, billingCycle === "monthly" && billingUi.cycleButtonActive]}
                  onPress={() => setBillingCycle("monthly")}
                >
                  <Text style={[billingUi.cycleText, billingCycle === "monthly" && billingUi.cycleTextActive]}>Monthly · ₹499</Text>
                </Pressable>
                <Pressable
                  style={[billingUi.cycleButton, billingCycle === "yearly" && billingUi.cycleButtonActive]}
                  onPress={() => setBillingCycle("yearly")}
                >
                  <Text style={[billingUi.cycleText, billingCycle === "yearly" && billingUi.cycleTextActive]}>Yearly · ₹4,999</Text>
                </Pressable>
              </View>
            )}
            <Pressable
              style={[billingUi.button, billingBusy && billingUi.buttonDisabled]}
              onPress={openBilling}
              disabled={billingBusy}
            >
              <Text style={[billingUi.buttonText, billingBusy && billingUi.buttonTextDisabled]}>
                {subscription.status === "trialing" && !subscription.intro_payment_paid
                  ? "Pay ₹1 to activate intro"
                  : billingBusy
                  ? "Opening…"
                  : subscription.gateway_configured
                    ? subscription.status === "active"
                      ? "Manage billing"
                      : billingCycle === "yearly"
                        ? "Pay ₹4,999 yearly"
                        : "Pay ₹499 monthly"
                    : "Razorpay setup pending"}
              </Text>
            </Pressable>
            <Text style={billingUi.note}>
              One feature plan · ₹1 for 21 days · ₹499/month or ₹4,999/year · 7-day payment notice
            </Text>
          </View>
        )}
        {(workspaceTab === "home" || (workspaceTab === "stock" && !activeOperation)) && <>
        <View style={s.mobileHero}>
          <Text style={s.heroKicker}>{t(language, "chooseAction")}</Text>
          <Text style={s.heroTitle}>{t(language, "simpleAction")}</Text>
          <View style={s.quickRow}>
            <Pressable
              style={[s.quick, activeOperation === "stock_in" && s.quickActive]}
              onPress={() => {
                setType("stock_in");
                setActiveOperation("stock_in");
                setWorkspaceTab("stock");
              }}
            >
              <Text style={s.quickSymbol}>＋</Text>
              <Text style={s.quickText}>{t(language, "stockIn")}</Text>
              <Text style={actionUi.quickHint}>{t(language, "addReceived")}</Text>
            </Pressable>
            <Pressable
              style={[
                s.quick,
                activeOperation === "stock_out" && s.quickActive,
              ]}
              onPress={() => {
                setType("stock_out");
                setActiveOperation("stock_out");
                setWorkspaceTab("stock");
              }}
            >
              <Text style={s.quickSymbol}>−</Text>
              <Text style={s.quickText}>{t(language, "sell")}</Text>
              <Text style={actionUi.quickHint}>{t(language, "removeSold")}</Text>
            </Pressable>
          </View>
        </View>
        {workspaceTab === "home" && <View style={s.metrics}>
          <Metric
            label={t(language, "differentProducts")}
            value={products.length}
            hint={t(language, "catalogueItems")}
          />
          <Metric
            label={t(language, "unitsAvailable")}
            value={total.toFixed(0)}
            hint={t(language, "stockPieces")}
          />
          <Metric
            label={t(language, "needRestocking")}
            value={risk}
            hint={t(language, "stockRisk")}
            attention={risk > 0}
          />
        </View>}
        </>}
        {workspaceTab === "business" && <View style={growthUi.panel}>
          <Text style={growthUi.kicker}>CUSTOMERS & SUPPLIERS</Text>
          <Text style={growthUi.title}>Credit and purchases, kept simple.</Text>
          <Text style={growthUi.copy}>Record udhari, partial payments and supplier purchases from one compact workspace.</Text>
          <View style={workspaceUi.buttonRow}>
            <Pressable style={workspaceUi.primaryButton} onPress={() => setUdhariOpen(true)}><Text style={workspaceUi.primaryText}>+ Record udhari</Text></Pressable>
            <Pressable style={workspaceUi.secondaryButton} onPress={() => setPurchaseOpen(true)}><Text style={workspaceUi.secondaryText}>+ Purchase</Text></Pressable>
          </View>
          <View style={workspaceUi.businessStats}>
            <View style={workspaceUi.businessStat}><Text style={workspaceUi.statNumber}>{customers.length}</Text><Text style={workspaceUi.statLabel}>Customers</Text></View>
            <View style={workspaceUi.businessStat}><Text style={workspaceUi.statNumber}>{suppliers.length}</Text><Text style={workspaceUi.statLabel}>Suppliers</Text></View>
            <View style={workspaceUi.businessStat}><Text style={workspaceUi.statNumber}>{udhari.length}</Text><Text style={workspaceUi.statLabel}>Entries</Text></View>
          </View>
          <Text style={workspaceUi.sectionLabel}>RECENT ACTIVITY</Text>
          <View style={workspaceUi.modeRow}>{(["given", "received", "purchase"] as const).map((feed) => <Pressable key={feed} onPress={() => setBusinessFeed(feed)} style={[workspaceUi.mode, businessFeed === feed && workspaceUi.modeActive]}><Text style={[workspaceUi.modeText, businessFeed === feed && workspaceUi.modeTextActive]}>{feed === "given" ? "Given" : feed === "received" ? "Received" : "Purchase"}</Text></Pressable>)}</View>
          <Field label="Search customer or supplier" value={businessSearch} onChangeText={setBusinessSearch} placeholder="Type name, phone or bill number" />
          <ScrollView nestedScrollEnabled style={{ maxHeight: 310, marginTop: 4 }}>
            {businessFeed === "purchase" ? purchases.filter((entry) => `${entry.supplier_name ?? ""} ${entry.supplier_phone ?? ""} ${entry.bill_number ?? ""}`.toLowerCase().includes(businessSearch.trim().toLowerCase())).map((entry) => <Pressable key={entry.id} accessibilityRole="button" accessibilityLabel={`Open dealer history for ${entry.supplier_name || "direct purchase"}`} onPress={() => entry.supplier_id && setSupplierLedgerId(Number(entry.supplier_id))} style={workspaceUi.businessRow}><View style={{ flex: 1 }}><Text style={workspaceUi.businessName}>{entry.supplier_name || "Direct purchase"}</Text><Text style={workspaceUi.businessMeta}>{entry.bill_number || entry.purchase_date || "Purchase"} · Paid ₹{Number(entry.paid_amount || 0).toFixed(0)} · Left ₹{Math.max(0, Number(entry.amount) - Number(entry.paid_amount || 0)).toFixed(0)}{entry.created_by_name ? ` · By ${entry.created_by_name}` : ""}</Text></View><Text style={workspaceUi.businessAmount}>₹{Number(entry.amount).toFixed(0)}</Text></Pressable>) : udhari.filter((entry) => entry.entry_type === (businessFeed === "given" ? "credit" : "payment") && `${entry.customer_name ?? ""} ${entry.customer_phone ?? ""}`.toLowerCase().includes(businessSearch.trim().toLowerCase())).map((entry) => <View key={entry.id} style={{ marginBottom: 12 }}><Pressable accessibilityRole="button" accessibilityLabel={`Open udhari history for ${entry.customer_name || "customer"}`} onPress={() => entry.customer_id && setCustomerLedgerId(Number(entry.customer_id))} style={workspaceUi.businessRow}><View style={{ flex: 1 }}><Text style={workspaceUi.businessName}>{entry.customer_name || "Customer"}</Text><Text style={workspaceUi.businessMeta}>{entry.entry_type === "payment" ? "Payment received" : "Credit given"}{entry.due_date ? ` · Due ${entry.due_date}` : ""}{entry.created_by_name ? ` · By ${entry.created_by_name}` : ""}</Text></View><Text style={[workspaceUi.businessAmount, entry.entry_type === "payment" && workspaceUi.paidAmount]}>{entry.entry_type === "payment" ? "+" : "−"}₹{Number(entry.amount).toFixed(0)}</Text></Pressable>{entry.entry_type === "credit" && <Pressable accessibilityRole="button" accessibilityLabel={`Prepare WhatsApp reminder for ${entry.customer_name || "customer"}`} onPress={() => confirmUdhariDraft(entry)} style={workspaceUi.secondaryButton}><Text style={workspaceUi.secondaryText}>WhatsApp draft</Text></Pressable>}</View>)}
          </ScrollView>
          {businessFeed === "purchase" && suppliers.map((supplier) => { const supplierPurchases = purchases.filter((purchase) => Number(purchase.supplier_id) === Number(supplier.id)); const due = supplierPurchases.reduce((sum, purchase) => sum + outstandingPurchase(purchase), 0); return supplierPurchases.length ? <Pressable key={supplier.id} accessibilityRole="button" accessibilityLabel={`Open dealer history for ${supplier.name}`} onPress={() => setSupplierLedgerId(Number(supplier.id))} style={workspaceUi.businessRow}><View style={workspaceUi.businessCopy}><Text style={workspaceUi.businessName}>{supplier.name}</Text><Text style={workspaceUi.businessMeta}>{supplierPurchases.length} purchase(s) · Tap for full dealer history</Text></View><Text style={workspaceUi.businessAmount}>₹{due.toFixed(0)}</Text></Pressable> : null; })}
          <Text style={growthUi.status}>WhatsApp opens a draft. Review and tap Send yourself; no message is sent automatically.</Text>
        </View>}
        {workspaceTab === "stock" && <>
        {activeOperation ? (
          <View style={s.panel}>
            <View style={actionUi.formHeader}>
              <Pressable
                onPress={() => setActiveOperation(null)}
                style={actionUi.backButton}
              >
                <Text style={actionUi.backText}>← Back to actions</Text>
              </Pressable>
              <Pressable
                onPress={() => {
                  const next = type === "stock_in" ? "stock_out" : "stock_in";
                  setType(next);
                  setActiveOperation(next);
                }}
                style={actionUi.switchButton}
              >
                <Text style={actionUi.switchText}>
                  {type === "stock_in"
                    ? "Switch to Sell"
                    : "Switch to Stock In"}
                </Text>
              </Pressable>
            </View>
            <Text style={s.panelKicker}>
              {type === "stock_in" ? "ADD INVENTORY" : "RECORD A SALE"}
            </Text>
            <Text style={s.panelTitle}>
              {type === "stock_in" ? "Stock In" : "Sell products"}
            </Text>
            <Text style={actionUi.formHelp}>
              {type === "stock_in"
                ? "Scan or select products that have arrived at your store."
                : "Scan or select products the customer is buying."}
            </Text>
            <Pressable
              style={s.scanButton}
              onPress={() => setScannerOpen(true)}
            >
              <Text style={s.scanIcon}>▣</Text>
              <View style={s.scanCopy}>
                <Text style={s.scanTitle}>
                  {type === "stock_in"
                    ? "Scan products to add"
                    : "Scan products being sold"}
                </Text>
                <Text style={s.scanHint}>
                  EAN, UPC, QR and common retail codes
                </Text>
              </View>
              <Text style={s.scanArrow}>›</Text>
            </Pressable>
            <Text style={s.or}>OR CHOOSE MANUALLY</Text>
            <Text style={actionUi.formHelp}>
              Your business category is selected during setup. For products
              without a barcode, create them here and choose the selling unit.
            </Text>
            <SearchChoices label="Choose product" query={productSearch} onQuery={(value) => { setProductSearch(value); setSelected(null); }} choices={filteredProducts.map((p) => ({ id: p.id, name: p.name, detail: [unitLabel(p.unit), p.sku, p.barcode].filter(Boolean).join(" · ") }))} selectedId={selected} onSelect={(id) => { setSelected(id); setProductSearch(products.find((p) => p.id === id)?.name ?? ""); }} placeholder="Search by name, SKU, or barcode" />
            <Field
              label="Quantity / weight"
              value={quantity}
              onChangeText={(value) => setQuantity(sanitizeDecimalInput(value))}
              keyboardType="decimal-pad"
            />
            <Button
              text={type === "stock_in" ? "Add to Stock" : "Confirm Sale"}
              // Do not pass the React Native press event into `record`:
              // its first parameter is the explicit shortage-override flag.
              // Passing the event made every normal sale look approved.
              onPress={() => { void record(); }}
              disabled={loading || selected == null}
            />
            <View style={actionUi.manualCard}>
              <Text style={actionUi.manualTitle}>No barcode? Add manually</Text>
              <Text style={actionUi.manualText}>
                Works for chicken, vegetables, grains, oil, packets and any item
                sold by weight or count.
              </Text>
              <Field
                label="New product name"
                value={manualName}
                onChangeText={setManualName}
                placeholder="Chicken curry cut"
              />
              <Field
                label="SKU (optional)"
                value={manualSku}
                onChangeText={setManualSku}
                placeholder="Internal code"
              />
              <Text style={s.label}>Unit</Text>
              <View style={workspaceUi.wrapChoices}>
                {PRODUCT_UNITS.map((unit) => (
                  <Chip
                    key={unit.value}
                    active={manualUnit === unit.value}
                    text={unit.label}
                    onPress={() => setManualUnit(unit.value)}
                  />
                ))}
              </View>
              <Field
                label="Opening stock quantity"
                value={manualOpeningQuantity}
                onChangeText={(value) => setManualOpeningQuantity(sanitizeDecimalInput(value))}
                keyboardType="decimal-pad"
              />
              <Field
                label="Minimum stock alert"
                value={manualMinimumStock}
                onChangeText={(value) => setManualMinimumStock(sanitizeDecimalInput(value))}
                keyboardType="decimal-pad"
              />
              <Button
                text={manualBusy ? "Creating…" : "Create product & stock in"}
                onPress={createManualProduct}
                disabled={manualBusy || !manualName.trim()}
              />
            </View>
          </View>
        ) : (
          <View style={actionUi.prompt}>
            <Text style={actionUi.promptIcon}>↑</Text>
            <View style={actionUi.promptCopy}>
              <Text style={actionUi.promptTitle}>
                Choose Stock In or Sell above
              </Text>
              <Text style={actionUi.promptText}>
                The correct scanner and quantity form will open here.
              </Text>
            </View>
          </View>
        )}
        <View style={s.panel}>
          <View style={s.rowBetween}>
            <View style={inventoryUi.headingCopy}>
              <Text style={s.panelKicker}>LIVE BALANCES</Text>
              <Text style={s.panelTitle}>Current inventory</Text>
            </View>
            <Text style={s.synced}>● Synced</Text>
          </View>
          {products.map((p) => {
            const qty = byId.get(p.id) ?? 0;
            return (
              <View key={p.id} style={s.inventoryRow}>
                <View style={inventoryUi.productCopy}>
                  <Text style={s.productName}>{p.name}</Text>
                  <Text style={s.productSku}>{p.sku || "No SKU"}</Text>
                </View>
                <View style={inventoryUi.balance}>
                  <Text style={s.qty}>{qty}</Text>
                  <Text
                    style={[s.status, qty <= Number(p.minimum_stock) && s.risk]}
                  >
                    {qty < 0
                      ? `Mismatch · ${Math.abs(qty)} ${unitLabel(p.unit)} not entered`
                      : qty === 0
                        ? "Out of stock"
                      : qty <= Number(p.minimum_stock)
                        ? "Needs restocking"
                        : "Stock available"}
                  </Text>
                </View>
              </View>
            );
          })}
        </View>
        </>}
        {workspaceTab === "reports" && <>
        <View style={s.panel}>
          <Text style={s.panelKicker}>DATE-WISE ACTIVITY</Text>
          <Text style={s.panelTitle}>What changed each day</Text>
          <Text style={historyUi.explanation}>
            Received means stock added. Removed means stock sold, used, damaged,
            or otherwise taken out.
          </Text>
          {daily.length ? (
            daily.map((day) => (
              <View key={day.date} style={historyUi.dayRow}>
                <Text style={historyUi.date}>
                  {new Date(`${day.date}T00:00:00`).toLocaleDateString(
                    "en-IN",
                    { day: "numeric", month: "short", year: "numeric" },
                  )}
                </Text>
                <View style={historyUi.dayValues}>
                  <View style={historyUi.dayMetric}>
                    <Text style={historyUi.dayLabel}>RECEIVED</Text>
                    <Text style={historyUi.stockIn}>＋{day.stockIn}</Text>
                  </View>
                  <View style={historyUi.dayMetric}>
                    <Text style={historyUi.dayLabel}>REMOVED</Text>
                    <Text style={historyUi.stockOut}>−{day.stockOut}</Text>
                  </View>
                </View>
              </View>
            ))
          ) : (
            <Text style={s.copy}>No stock activity recorded yet.</Text>
          )}
        </View>
        <View style={s.panel}>
          <Text style={s.panelKicker}>COMPLETE MOVEMENT DETAILS</Text>
          <Text style={s.panelTitle}>Product activity ledger</Text>
          <Text style={historyUi.explanation}>
            Filter the list, then scroll inside the box. Every entry shows the
            exact stock balance after that operation.
          </Text>
          <Text style={ledgerUi.filterLabel}>MOVEMENT TYPE</Text>
          <View style={ledgerUi.filterRow}>
            <Chip
              text="All"
              active={ledgerType === "all"}
              onPress={() => setLedgerType("all")}
            />
            <Chip
              text="Stock In"
              active={ledgerType === "stock_in"}
              onPress={() => setLedgerType("stock_in")}
            />
            <Chip
              text="Stock Out"
              active={ledgerType === "stock_out"}
              onPress={() => setLedgerType("stock_out")}
            />
          </View>
          <SearchChoices label="Find a product" query={ledgerSearch} onQuery={(value) => { setLedgerSearch(value); setLedgerProduct(null); }} choices={products.map((product) => ({ id: product.id, name: product.name }))} selectedId={ledgerProduct} onSelect={(id) => { setLedgerProduct(id); setLedgerSearch(products.find((product) => product.id === id)?.name ?? ""); }} placeholder="Search product name" />
          <Chip text="Show all products" active={ledgerProduct === null} onPress={() => { setLedgerProduct(null); setLedgerSearch(""); }} />
          <View style={ledgerUi.resultBar}>
            <Text style={ledgerUi.resultText}>
              {filteredMovements.length} matching transaction
              {filteredMovements.length === 1 ? "" : "s"}
            </Text>
            <Text style={ledgerUi.scrollHint}>Scroll inside ↓</Text>
          </View>
          <ScrollView
            style={ledgerUi.listViewport}
            contentContainerStyle={ledgerUi.listContent}
            nestedScrollEnabled
            showsVerticalScrollIndicator
          >
            {filteredMovements.length ? (
              filteredMovements.map((movement) => {
                const product = products.find(
                    (item) => Number(item.id) === Number(movement.product_id),
                  ),
                  isIn = Number(movement.quantity_delta) > 0,
                  date = new Date(movement.movement_date.replace(" ", "T"));
                return (
                  <View key={movement.movement_uuid} style={ledgerUi.entry}>
                    <View style={ledgerUi.topRow}>
                      <View style={ledgerUi.productCopy}>
                        <Text style={ledgerUi.product}>
                          {movement.product_name ||
                            product?.name ||
                            "Deleted product"}
                        </Text>
                        <Text style={ledgerUi.date}>
                          {date.toLocaleDateString("en-IN", {
                            day: "numeric",
                            month: "short",
                            year: "numeric",
                          })}{" "}
                          ·{" "}
                          {date.toLocaleTimeString("en-IN", {
                            hour: "2-digit",
                            minute: "2-digit",
                          })}
                        </Text>
                      </View>
                      <View
                        style={[
                          ledgerUi.typeBadge,
                          isIn ? ledgerUi.inBadge : ledgerUi.outBadge,
                        ]}
                      >
                        <Text
                          style={[
                            ledgerUi.typeText,
                            isIn ? ledgerUi.inText : ledgerUi.outText,
                          ]}
                        >
                          {isIn ? "STOCK IN" : "STOCK OUT"}
                        </Text>
                      </View>
                    </View>
                    <View style={ledgerUi.values}>
                      <View style={ledgerUi.valueCell}>
                        <Text style={ledgerUi.valueLabel}>
                          {isIn ? "QUANTITY ADDED" : "QUANTITY REMOVED"}
                        </Text>
                        <Text
                          style={[
                            ledgerUi.change,
                            isIn ? ledgerUi.inText : ledgerUi.outText,
                          ]}
                        >
                          {isIn ? "＋" : "−"}
                          {Math.abs(Number(movement.quantity_delta))}
                        </Text>
                      </View>
                      <View style={ledgerUi.valueCell}>
                        <Text style={ledgerUi.valueLabel}>UPDATED STOCK</Text>
                        <Text style={ledgerUi.balance}>
                          {Number(movement.quantity_after)}
                        </Text>
                      </View>
                    </View>
                    {movement.reason ? (
                      <Text style={ledgerUi.reason}>
                        Note: {movement.reason}
                      </Text>
                    ) : null}
                  </View>
                );
              })
            ) : (
              <View style={ledgerUi.empty}>
                <Text style={ledgerUi.emptyText}>
                  No transactions match these filters.
                </Text>
              </View>
            )}
          </ScrollView>
          <Text style={ledgerUi.footnote}>
            History is limited to the latest {movements.length} transaction
            {movements.length === 1 ? "" : "s"} loaded for this store.
          </Text>
        </View>
        <View style={advisorUi.panel}>
          <View style={advisorUi.heading}>
            <View>
              <Text style={advisorUi.kicker}>STOQENTA INTELLIGENCE</Text>
              <Text style={advisorUi.title}>Inventory advisor</Text>
            </View>
            <View style={advisorUi.live}>
              <Text style={advisorUi.liveText}>● LIVE</Text>
            </View>
          </View>
          <Text style={advisorUi.copy}>
            Recommendations use current balances and the latest 100 stock
            movements. “Removed” is not always a sale.
          </Text>
          <View style={advisorUi.morning}>
            <Text style={advisorUi.morningIcon}>☀</Text>
            <View style={advisorUi.morningCopy}>
              <Text style={advisorUi.morningTitle}>
                Morning Stock Brief · 8:00 AM
              </Text>
              <Text style={advisorUi.morningText}>
                Delivered daily even when the dashboard is closed or logged out.
              </Text>
            </View>
          </View>
          <View style={advisorUi.stats}>
            <View style={advisorUi.stat}>
              <Text style={advisorUi.statValue}>
                {bestSeller?.product.name ?? "No data yet"}
              </Text>
              <Text style={advisorUi.statLabel}>TOP STOCK-OUT ITEM</Text>
              <Text style={advisorUi.statHint}>
                {bestSeller
                  ? `${bestSeller.sold} units removed`
                  : "Record Stock Out first"}
              </Text>
            </View>
            <View style={advisorUi.stat}>
              <Text style={advisorUi.statValue}>
                {risk} {risk === 1 ? "product" : "products"}
              </Text>
              <Text style={advisorUi.statLabel}>NEED RESTOCKING</Text>
              <Text style={advisorUi.statHint}>At or below minimum level</Text>
            </View>
          </View>
          {aiNotices.length ? (
            aiNotices.map((notice, index) => (
              <View key={`${notice.title}-${index}`} style={advisorUi.notice}>
                <View
                  style={[
                    advisorUi.noticeIcon,
                    notice.tone === "urgent"
                      ? advisorUi.urgent
                      : notice.tone === "warning"
                        ? advisorUi.warning
                        : notice.tone === "good"
                          ? advisorUi.good
                          : advisorUi.info,
                  ]}
                >
                  <Text style={advisorUi.noticeSymbol}>
                    {notice.tone === "urgent"
                      ? "!"
                      : notice.tone === "good"
                        ? "★"
                        : "↗"}
                  </Text>
                </View>
                <View style={advisorUi.noticeCopy}>
                  <Text style={advisorUi.noticeTitle}>{notice.title}</Text>
                  <Text style={advisorUi.noticeText}>{notice.copy}</Text>
                </View>
              </View>
            ))
          ) : (
            <View style={advisorUi.empty}>
              <Text style={advisorUi.emptyText}>
                No advice yet. Add products and record Stock In or Stock Out to
                begin.
              </Text>
            </View>
          )}
        </View>
        <View style={summaryUi.panel}>
          <Text style={summaryUi.kicker}>INVENTORY TOTALS</Text>
          <Text style={summaryUi.title}>A clear view of your stock.</Text>
          <Text style={summaryUi.intro}>
            Current stock is the balance available now. Received and Removed
            show activity from the latest 100 transactions.
          </Text>
          <View style={summaryUi.grid}>
            <View style={summaryUi.tile}>
              <Text style={summaryUi.tileLabel}>CURRENT STOCK</Text>
              <Text style={summaryUi.remaining}>{total.toFixed(0)}</Text>
              <Text style={summaryUi.tileHint}>units available now</Text>
            </View>
            <View style={summaryUi.tile}>
              <Text style={summaryUi.tileLabel}>RECEIVED</Text>
              <Text style={summaryUi.inValue}>＋{totalIn}</Text>
              <Text style={summaryUi.tileHint}>units added</Text>
            </View>
            <View style={summaryUi.tile}>
              <Text style={summaryUi.tileLabel}>REMOVED</Text>
              <Text style={summaryUi.outValue}>−{totalOut}</Text>
              <Text style={summaryUi.tileHint}>sold, used, or damaged</Text>
            </View>
          </View>
          <Text style={summaryUi.note}>
            Example: Current Stock 9 means 9 units are physically expected to
            remain in this store.
          </Text>
        </View>
        </>}
        {workspaceTab === "account" && <>
        <View style={s.panel}>
          <Text style={s.panelKicker}>STORE & DEVICE</Text><Text style={s.panelTitle}>Your workspace</Text>
          <Text style={s.copy}>This phone is currently showing {store?.name ?? "your store"}. Your records stay linked to the staff login that created them.</Text>
          <Text style={s.label}>AVAILABLE STORES</Text>
          {stores.map((item) => <View key={item.id} style={workspaceUi.accountRow}><Text style={workspaceUi.accountName}>{item.name}</Text><Text style={workspaceUi.accountMeta}>{item.id === store?.id ? "Current store" : "Select from web"}</Text></View>)}
          <Text style={workspaceUi.sectionLabel}>{t(language, "shopOwnerContact")}</Text>
          <Text style={s.copy}>Save the shop owner’s WhatsApp/mobile number once. It stays private; Stoqenta never sends it to customers automatically.</Text>
          <Field label={t(language, "ownerMobile")} value={ownerPhone} onChangeText={setOwnerPhone} keyboardType="phone-pad" placeholder="9876543210" />
          <Pressable accessibilityRole="button" onPress={() => void saveOwnerPhone()} disabled={businessBusy} style={workspaceUi.secondaryButton}><Text style={workspaceUi.secondaryText}>{businessBusy ? "Saving…" : t(language, "saveOwnerNumber")}</Text></Pressable>
          <Text style={workspaceUi.sectionLabel}>{t(language, "language").toUpperCase()}</Text>
          <LanguagePicker language={language} onChange={onLanguage} />
          <Text style={s.copy}>{t(language, "languageActive")}</Text>
        </View>
        {org?.role_key === "owner" && <View style={s.panel}>
          <Text style={s.panelKicker}>STAFF LOGINS</Text><Text style={s.panelTitle}>Your team, accountable</Text>
          <Text style={s.copy}>Create a separate username and password for each manager or cashier. Every stock movement, Udhari entry and purchase records who added it.</Text>
          <Pressable accessibilityRole="button" onPress={() => setStaffOpen(true)} style={workspaceUi.ownerAction}><Text style={workspaceUi.ownerActionText}>+ Add staff login</Text></Pressable>
          {staff.map((member) => <View key={member.user_id} style={workspaceUi.accountRow}><View><Text style={workspaceUi.accountName}>{member.display_name}</Text><Text style={workspaceUi.accountMeta}>@{member.user_login} · {member.role_key}</Text></View><Text style={workspaceUi.accountMeta}>{member.status}</Text></View>)}
        </View>}
        <View style={s.panel}>
          <Text style={s.panelKicker}>STAFF SALARY & ADVANCE</Text><Text style={s.panelTitle}>{org?.role_key === "owner" ? "Payments your team received" : "Your recorded payments"}</Text>
          <Text style={s.copy}>{org?.role_key === "owner" ? "See payment history by staff member, month, and date. Staff may enter their own received amount." : "Record any salary, advance, or other amount you received. The owner can see it."}</Text>
          <Pressable accessibilityRole="button" onPress={() => setStaffPaymentOpen(true)} style={workspaceUi.ownerAction}><Text style={workspaceUi.ownerActionText}>+ Record payment received</Text></Pressable>
          {staffPayments.slice(0, 12).map((payment) => <View key={payment.id} style={workspaceUi.accountRow}><View><Text style={workspaceUi.accountName}>{payment.staff_name || "Staff"} · {payment.payment_type}</Text><Text style={workspaceUi.accountMeta}>{payment.payment_date}{payment.recorded_by_name ? ` · Recorded by ${payment.recorded_by_name}` : ""}</Text></View><Text style={workspaceUi.accountName}>₹{Number(payment.amount).toFixed(0)}</Text></View>)}
        </View>
        <Pressable onPress={onLogout}>
          <Text style={s.logout}>{t(language, "logout")}</Text>
        </Pressable>
        </>}
      </ScrollView>
      <View style={workspaceUi.bottomNav}>
        {([ ["home", "⌂", t(language, "home")], ["stock", "▣", t(language, "stock")], ["business", "₹", t(language, "udhari")], ["reports", "▤", t(language, "reports")], ["account", "☰", t(language, "account")] ] as [WorkspaceTab, string, string][]).map(([tab, icon, label]) => <Pressable key={tab} accessibilityRole="tab" accessibilityLabel={label} accessibilityState={{ selected: workspaceTab === tab }} onPress={() => setWorkspaceTab(tab)} style={[workspaceUi.bottomItem, workspaceTab === tab && workspaceUi.bottomItemActive]}><Text style={[workspaceUi.bottomIcon, workspaceTab === tab && workspaceUi.bottomTextActive]}>{icon}</Text><Text style={[workspaceUi.bottomText, workspaceTab === tab && workspaceUi.bottomTextActive]}>{label}</Text></Pressable>)}
      </View>
      <Modal visible={udhariOpen} transparent animationType="slide" onRequestClose={() => setUdhariOpen(false)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
          <View style={workspaceUi.modalHeading}><Text style={s.panelTitle}>Record udhari</Text><Pressable onPress={() => setUdhariOpen(false)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <Text style={s.copy}>Credit adds to the customer's due balance. Payment records a collection.</Text>
          <View style={workspaceUi.modeRow}>{(["credit", "payment"] as const).map((mode) => <Pressable key={mode} onPress={() => setCreditForm((current) => ({ ...current, entry_type: mode }))} style={[workspaceUi.mode, creditForm.entry_type === mode && workspaceUi.modeActive]}><Text style={[workspaceUi.modeText, creditForm.entry_type === mode && workspaceUi.modeTextActive]}>{mode === "credit" ? "Give credit" : "Receive payment"}</Text></Pressable>)}</View>
          <SearchChoices label="Find customer by name or phone" query={customerSearch} onQuery={(value) => { setCustomerSearch(value); setCreditCustomerId(null); setCreditForm((current) => ({ ...current, customer_name: value })); }} choices={(remoteCustomerMatches ?? customers).map((customer) => ({ id: Number(customer.id), name: customer.name, detail: customer.phone }))} selectedId={creditCustomerId} onSelect={(id) => { setCreditCustomerId(id); const chosen = (remoteCustomerMatches ?? customers).find((customer) => Number(customer.id) === id); if (chosen && !customers.some((customer) => Number(customer.id) === id)) setCustomers((current) => [...current, chosen]); setCustomerSearch(chosen?.name ?? ""); }} placeholder="Type a customer name or phone" incomplete={customers.length >= 200 && !customerSearchComplete} />
          {!creditCustomerId && customers.length >= 200 && !customerSearchComplete && <Text style={workspaceUi.choiceHint}>Search is incomplete until the server search is available.</Text>}
          {!creditCustomerId && <>
          <Text style={workspaceUi.choiceHint}>For a new customer, type their name in the search box above.</Text>
          <Field label="Customer WhatsApp number" value={creditForm.customer_phone} onChangeText={(customer_phone) => setCreditForm((current) => ({ ...current, customer_phone }))} keyboardType="phone-pad" placeholder="9876543210" />
          </>}
          <Field label="Amount" value={creditForm.amount} onChangeText={(amount) => setCreditForm((current) => ({ ...current, amount: sanitizeDecimalInput(amount) }))} keyboardType="decimal-pad" placeholder="0" />
          <DateField label="Due date (optional)" value={creditForm.due_date} onChange={(due_date) => setCreditForm((current) => ({ ...current, due_date }))} />
          <Field label="Note (optional)" value={creditForm.note} onChangeText={(note) => setCreditForm((current) => ({ ...current, note }))} placeholder="Items / payment note" />
        </ScrollView><View style={workspaceUi.modalFooter}><Button text={businessBusy ? "Saving…" : "Save udhari"} onPress={saveUdhari} disabled={businessBusy} /></View></View></View>
      </Modal>
      <Modal visible={purchaseOpen} transparent animationType="slide" onRequestClose={() => setPurchaseOpen(false)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
          <View style={workspaceUi.modalHeading}><Text style={s.panelTitle}>Record purchase</Text><Pressable onPress={() => setPurchaseOpen(false)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <SearchChoices label="Find supplier (optional)" query={supplierSearch} onQuery={(value) => { setSupplierSearch(value); setPurchaseSupplierId(null); setPurchaseForm((current) => ({ ...current, supplier_name: value })); }} choices={suppliers.map((supplier) => ({ id: Number(supplier.id), name: supplier.name, detail: supplier.phone }))} selectedId={purchaseSupplierId} onSelect={(id) => { setPurchaseSupplierId(id); setSupplierSearch(suppliers.find((supplier) => Number(supplier.id) === id)?.name ?? ""); }} placeholder="Type supplier name or phone" />
          {!purchaseSupplierId && <>
          <Field label="Supplier name (optional)" value={purchaseForm.supplier_name} onChangeText={(supplier_name) => setPurchaseForm((current) => ({ ...current, supplier_name }))} placeholder="Supplier / wholesaler" />
          <Field label="Supplier phone (optional)" value={purchaseForm.supplier_phone} onChangeText={(supplier_phone) => setPurchaseForm((current) => ({ ...current, supplier_phone }))} keyboardType="phone-pad" placeholder="9876543210" />
          </>}
          <Field label="Purchase amount" value={purchaseForm.amount} onChangeText={(amount) => setPurchaseForm((current) => ({ ...current, amount: sanitizeDecimalInput(amount) }))} keyboardType="decimal-pad" placeholder="0" />
          <Field label="Amount paid" value={purchaseForm.paid_amount} onChangeText={(paid_amount) => setPurchaseForm((current) => ({ ...current, paid_amount: sanitizeDecimalInput(paid_amount) }))} keyboardType="decimal-pad" placeholder="0" />
          <Field label="Bill number (optional)" value={purchaseForm.bill_number} onChangeText={(bill_number) => setPurchaseForm((current) => ({ ...current, bill_number }))} placeholder="Invoice / bill number" />
          <DateField label="Payment due date (optional)" value={purchaseForm.due_date} onChange={(due_date) => setPurchaseForm((current) => ({ ...current, due_date }))} />
        </ScrollView><View style={workspaceUi.modalFooter}><Button text={businessBusy ? "Saving…" : "Save purchase"} onPress={savePurchase} disabled={businessBusy} /></View></View></View>
      </Modal>
      <Modal visible={!!selectedCustomerLedger} transparent animationType="slide" onRequestClose={() => setCustomerLedgerId(null)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard}>
          <View style={workspaceUi.modalHeading}><View><Text style={s.panelTitle}>{selectedCustomerLedger?.name ?? "Customer"}</Text><Text style={workspaceUi.choiceHint}>{selectedCustomerLedger?.phone || "Udhari history"}</Text></View><Pressable onPress={() => setCustomerLedgerId(null)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <View style={workspaceUi.businessRow}><View><Text style={workspaceUi.businessMeta}>CURRENT UDHARI LEFT</Text><Text style={workspaceUi.choiceHint}>All credit minus payments received</Text></View><Text style={workspaceUi.businessAmount}>₹{customerLedgerBalance.toFixed(0)}</Text></View>
          <Text style={workspaceUi.sectionLabel}>FULL HISTORY</Text>
          {customerLedgerEntries.map((entry) => <View key={entry.id} style={workspaceUi.accountRow}><View style={{ flex: 1 }}><Text style={workspaceUi.accountName}>{entry.entry_type === "payment" ? "Payment received" : "Udhari given"}</Text><Text style={workspaceUi.accountMeta}>{entry.created_at?.slice(0, 10) || entry.due_date || "Date unavailable"}{entry.due_date ? ` · Due ${entry.due_date}` : ""}{entry.note ? ` · ${entry.note}` : ""}</Text></View><Text style={[workspaceUi.businessAmount, entry.entry_type === "payment" && workspaceUi.paidAmount]}>{entry.entry_type === "payment" ? "+" : "−"}₹{Number(entry.amount).toFixed(0)}</Text></View>)}
        </ScrollView></View></View>
      </Modal>
      <Modal visible={!!selectedSupplierLedger} transparent animationType="slide" onRequestClose={() => setSupplierLedgerId(null)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard}>
          <View style={workspaceUi.modalHeading}><View><Text style={s.panelTitle}>{selectedSupplierLedger?.name ?? "Dealer"}</Text><Text style={workspaceUi.choiceHint}>{selectedSupplierLedger?.phone || "Purchase history"}</Text></View><Pressable onPress={() => setSupplierLedgerId(null)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <View style={workspaceUi.businessRow}><View><Text style={workspaceUi.businessMeta}>TOTAL DEALER BALANCE</Text><Text style={workspaceUi.choiceHint}>Outstanding across every purchase</Text></View><Text style={workspaceUi.businessAmount}>₹{supplierLedgerBalance.toFixed(0)}</Text></View>
          <Text style={workspaceUi.sectionLabel}>PURCHASE HISTORY</Text>
          {supplierLedgerEntries.map((entry) => <View key={entry.id} style={workspaceUi.accountRow}><View style={{ flex: 1 }}><Text style={workspaceUi.accountName}>{entry.bill_number || "Purchase"}</Text><Text style={workspaceUi.accountMeta}>{entry.purchase_date} · Paid ₹{Number(entry.settled_amount ?? entry.paid_amount ?? 0).toFixed(0)} · Left ₹{outstandingPurchase(entry).toFixed(0)}{entry.due_date ? ` · Due ${entry.due_date}` : ""}</Text>{outstandingPurchase(entry) > 0 && <Pressable accessibilityRole="button" onPress={() => { setPurchaseSettlementId(Number(entry.id)); setSettlementAmount(""); setSettlementDate(""); setSettlementNote(""); }}><Text style={workspaceUi.settleLink}>Settle dealer credit</Text></Pressable>}</View><Text style={workspaceUi.businessAmount}>₹{Number(entry.amount).toFixed(0)}</Text></View>)}
        </ScrollView></View></View>
      </Modal>
      <Modal visible={!!purchaseSettlementId} transparent animationType="slide" onRequestClose={() => setPurchaseSettlementId(null)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
          <View style={workspaceUi.modalHeading}><Text style={s.panelTitle}>Settle dealer credit</Text><Pressable onPress={() => setPurchaseSettlementId(null)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <Text style={s.copy}>Record the amount you paid to this dealer. Stoqenta keeps the payment date and remaining balance.</Text>
          <Field label="Amount paid now" value={settlementAmount} onChangeText={(value) => setSettlementAmount(sanitizeDecimalInput(value))} keyboardType="decimal-pad" placeholder="0" />
          <DateField label="Payment date (defaults to today)" value={settlementDate} onChange={setSettlementDate} />
          <Field label="Note (optional)" value={settlementNote} onChangeText={setSettlementNote} placeholder="Cash / UPI reference" />
        </ScrollView><View style={workspaceUi.modalFooter}><Button text={businessBusy ? "Saving…" : "Save dealer payment"} onPress={savePurchaseSettlement} disabled={businessBusy} /></View></View></View>
      </Modal>
      <Modal visible={staffOpen} transparent animationType="slide" onRequestClose={() => setStaffOpen(false)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard} keyboardShouldPersistTaps="handled">
          <View style={workspaceUi.modalHeading}><Text style={s.panelTitle}>Add staff login</Text><Pressable onPress={() => setStaffOpen(false)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          <Text style={s.copy}>Give every person their own login. Never share the owner password.</Text>
          <Field label="Staff name" value={staffForm.display_name} onChangeText={(display_name) => setStaffForm((current) => ({ ...current, display_name }))} placeholder="e.g. Raju" />
          <Field label="Designation (what they do)" value={staffForm.designation} onChangeText={(designation) => setStaffForm((current) => ({ ...current, designation }))} placeholder="e.g. Counter helper, delivery, cleaner" />
          <Field label="Unique User ID" value={staffForm.username} autoCapitalize="none" onChangeText={(username) => setStaffForm((current) => ({ ...current, username: username.replace(/\s/g, "").toLowerCase() }))} placeholder="e.g. raju_counter" />
          <Text style={workspaceUi.choiceHint}>This ID must be unique across all Stoqenta accounts. Use lowercase letters, numbers, dots, hyphens, or underscores.</Text>
          <Field label="Password" value={staffForm.password} secureTextEntry onChangeText={(password) => setStaffForm((current) => ({ ...current, password }))} placeholder="At least 8 characters" />
          <Text style={workspaceUi.choiceHint}>Choose access level: Cashier can handle products and stock. Manager can also manage stores and view team records. Designation is just the job title you type above.</Text>
          <View style={workspaceUi.modeRow}>{(["cashier", "manager"] as const).map((role) => <Pressable key={role} onPress={() => setStaffForm((current) => ({ ...current, role_key: role }))} style={[workspaceUi.mode, staffForm.role_key === role && workspaceUi.modeActive]}><Text style={[workspaceUi.modeText, staffForm.role_key === role && workspaceUi.modeTextActive]}>{role === "cashier" ? "Cashier" : "Manager"}</Text></Pressable>)}</View>
        </ScrollView><View style={workspaceUi.modalFooter}><Button text={businessBusy ? "Creating…" : "Create staff login"} onPress={saveStaff} disabled={businessBusy} /></View></View></View>
      </Modal>
      <Modal visible={staffPaymentOpen} transparent animationType="slide" onRequestClose={() => setStaffPaymentOpen(false)}>
        <View style={s.modalShade}><View style={workspaceUi.modalFrame}><ScrollView style={workspaceUi.modalBody} contentContainerStyle={workspaceUi.modalCard} keyboardShouldPersistTaps="handled">
          <View style={workspaceUi.modalHeading}><Text style={s.panelTitle}>Record staff payment</Text><Pressable onPress={() => setStaffPaymentOpen(false)}><Text style={workspaceUi.close}>×</Text></Pressable></View>
          {org?.role_key === "owner" && <SearchChoices label="Choose staff member" query={staffPaymentSearch} onQuery={(value) => { setStaffPaymentSearch(value); setStaffPaymentForm((current) => ({ ...current, staff_user_id: 0 })); }} choices={staff.filter((member) => member.status === "active" && member.role_key !== "owner").map((member) => ({ id: member.user_id, name: member.display_name, detail: member.role_key }))} selectedId={staffPaymentForm.staff_user_id || null} onSelect={(staff_user_id) => { setStaffPaymentForm((current) => ({ ...current, staff_user_id })); setStaffPaymentSearch(staff.find((member) => member.user_id === staff_user_id)?.display_name ?? ""); }} placeholder="Type staff name" />}
          <Text style={workspaceUi.choiceHint}>Advance = money taken before salary. Salary = regular wage payment. Other = bonus, travel or any other payment.</Text>
          <View style={workspaceUi.modeRow}>{(["advance", "salary", "other"] as const).map((kind) => <Pressable key={kind} onPress={() => setStaffPaymentForm((current) => ({ ...current, payment_type: kind }))} style={[workspaceUi.mode, staffPaymentForm.payment_type === kind && workspaceUi.modeActive]}><Text style={[workspaceUi.modeText, staffPaymentForm.payment_type === kind && workspaceUi.modeTextActive]}>{kind === "advance" ? "Advance" : kind === "salary" ? "Salary" : "Other"}</Text></Pressable>)}</View>
          <Field label="Amount" value={staffPaymentForm.amount} onChangeText={(amount) => setStaffPaymentForm((current) => ({ ...current, amount: sanitizeDecimalInput(amount) }))} keyboardType="decimal-pad" placeholder="0" />
          <DateField label="Date (defaults to today)" value={staffPaymentForm.payment_date} onChange={(payment_date) => setStaffPaymentForm((current) => ({ ...current, payment_date }))} />
          <Field label="Note (optional)" value={staffPaymentForm.note} onChangeText={(note) => setStaffPaymentForm((current) => ({ ...current, note }))} placeholder="Cash / UPI / reason" />
        </ScrollView><View style={workspaceUi.modalFooter}><Button text={businessBusy ? "Saving…" : "Save payment"} onPress={saveStaffPayment} disabled={businessBusy} /></View></View></View>
      </Modal>
      <BarcodeScanner
        visible={scannerOpen}
        movementType={type}
        onClose={() => setScannerOpen(false)}
        onScanned={handleBarcode}
        onUpdate={updateScannedStock}
      />
      <Modal
        visible={!!newBarcode}
        transparent
        animationType="slide"
        onRequestClose={() => setNewBarcode("")}
      >
        <View style={s.modalShade}>
          <ScrollView
            style={layoutUi.modalScroll}
            contentContainerStyle={s.modalCard}
            keyboardShouldPersistTaps="handled"
            keyboardDismissMode="on-drag"
          >
            <Text style={s.panelKicker}>NEW BARCODE</Text>
            <Text style={s.panelTitle}>Which product is this?</Text>
            <Text style={s.barcodeValue}>{newBarcode}</Text>
            <Field
              label="Type product name"
              value={newProductName}
              onChangeText={(value) => {
                setNewProductName(value);
                setLinkProductId(null);
              }}
              autoFocus
            />
            <Field
              label={
                type === "stock_in"
                  ? "How much quantity are you adding?"
                  : "How much quantity is being sold?"
              }
              value={String(pendingScanQuantity)}
              onChangeText={(value) =>
                setPendingScanQuantity(sanitizeDecimalInput(value))
              }
              keyboardType="decimal-pad"
              selectTextOnFocus
            />
            {suggestions.length > 0 && (
              <View style={historyUi.suggestions}>
                <Text style={historyUi.suggestionLabel}>
                  CHOOSE AN EXISTING PRODUCT
                </Text>
                {suggestions.map((product) => (
                  <Pressable
                    key={product.id}
                    style={[
                      historyUi.suggestion,
                      linkProductId === product.id &&
                        historyUi.suggestionActive,
                    ]}
                    onPress={() => {
                      setLinkProductId(product.id);
                      setNewProductName(product.name);
                    }}
                  >
                    <Text style={historyUi.suggestionName}>{product.name}</Text>
                    <Text style={historyUi.suggestionMeta}>
                      {product.sku || "Existing product"} · Link this barcode
                    </Text>
                  </Pressable>
                ))}
              </View>
            )}
            {!linkProductId && (
              <>
              <Field
                label="SKU (optional)"
                value={newSku}
                onChangeText={setNewSku}
              />
              <Text style={s.label}>Unit</Text>
              <View style={workspaceUi.wrapChoices}>
                {PRODUCT_UNITS.map((unit) => (
                  <Chip
                    key={unit.value}
                    active={newUnit === unit.value}
                    text={unit.label}
                    onPress={() => setNewUnit(unit.value)}
                  />
                ))}
              </View>
              </>
            )}
            <View style={newProductUi.quantityNotice}>
              <Text style={newProductUi.quantityNoticeTitle}>
                {type === "stock_in"
                  ? "FIRST STOCK WILL BE ADDED NOW"
                  : "SALE WILL BE RECORDED NOW"}
              </Text>
              <Text style={newProductUi.quantityNoticeText}>
                {type === "stock_in"
                  ? `Create once and immediately add ${pendingScanQuantity || 0} ${unitLabel(linkProductId ? products.find((item) => item.id === linkProductId)?.unit : newUnit)}. No repeated scanning is required.`
                  : `Saving will immediately remove ${pendingScanQuantity || 0} ${unitLabel(linkProductId ? products.find((item) => item.id === linkProductId)?.unit : newUnit)} from this product.`}
              </Text>
            </View>
            <Button
              text={
                creatingProduct
                  ? "Saving…"
                  : linkProductId
                    ? "Link barcode and update quantity"
                    : type === "stock_in"
                      ? "Create product with opening stock"
                      : "Create product and record sale"
              }
              onPress={createScannedProduct}
              disabled={
                creatingProduct ||
                !newProductName.trim() ||
                !parsePositiveQuantity(pendingScanQuantity)
              }
            />
            <Pressable onPress={() => setNewBarcode("")}>
              <Text style={s.cancel}>Cancel</Text>
            </Pressable>
          </ScrollView>
        </View>
      </Modal>
      {guide > 0 && (
        <Guide
          step={guide}
          onNext={() => {
            if (guide >= 3) {
              SecureStore.setItemAsync("stoqenta.guide_complete", "1");
              setGuide(0);
            } else setGuide(guide + 1);
          }}
          onSkip={() => {
            SecureStore.setItemAsync("stoqenta.guide_complete", "1");
            setGuide(0);
          }}
        />
      )}
    </SafeAreaView>
  );
}

function BarcodeScanner({
  visible,
  movementType,
  onClose,
  onScanned,
  onUpdate,
}: {
  visible: boolean;
  movementType: "stock_in" | "stock_out";
  onClose: () => void;
  onScanned: (
    result: BarcodeScanningResult,
    quantity: number,
  ) => Promise<ScannedProduct | null>;
  onUpdate: (product: ScannedProduct, quantity: number) => Promise<boolean>;
}) {
  const [permission, requestPermission] = useCameraPermissions(),
    [locked, setLocked] = useState(false),
    [updating, setUpdating] = useState(false),
    [quantity, setQuantity] = useState("1"),
    [lastProduct, setLastProduct] = useState<ScannedProduct | null>(null),
    [sessionUnits, setSessionUnits] = useState(0),
    [sessionItems, setSessionItems] = useState(0),
    [scanStatus, setScanStatus] = useState("Ready for the first barcode"),
    [hardwareBarcode, setHardwareBarcode] = useState("");
  const hardwareInput = useRef<TextInput>(null);
  useEffect(() => {
    if (visible) {
      setQuantity("1");
      setLastProduct(null);
      setSessionUnits(0);
      setSessionItems(0);
      setLocked(false);
      setUpdating(false);
      setScanStatus("Ready for the first barcode");
      setHardwareBarcode("");
      setTimeout(() => hardwareInput.current?.focus(), 250);
    }
  }, [visible]);
  const scan = async (result: BarcodeScanningResult) => {
    if (locked || updating) return;
    setLocked(true);
    const product = await onScanned(result, 1);
    if (!product) {
      setLocked(false);
      return;
    }
    if (lastProduct?.id === product.id) {
      const next = (parsePositiveQuantity(quantity) || 1) + 1;
      setQuantity(String(next));
      setScanStatus(`${product.name} scanned again · quantity is now ${next} ${unitLabel(product.unit)}`);
    } else if (lastProduct) {
      const units = parsePositiveQuantity(quantity) || 1;
      setUpdating(true);
      const saved = await onUpdate(lastProduct, units);
      setUpdating(false);
      if (!saved) {
        setScanStatus(
          `Could not save ${lastProduct.name}. Tap Update to retry.`,
        );
        setLocked(false);
        return;
      }
      setSessionUnits((total) => total + units);
      setSessionItems((total) => total + 1);
      setLastProduct(product);
      setQuantity("1");
      setScanStatus(
        `${lastProduct.name} saved automatically · now scanning ${product.name}`,
      );
    } else {
      setLastProduct(product);
      setQuantity("1");
      setScanStatus(`${product.name} detected · scan again or change quantity`);
    }
    setTimeout(() => setLocked(false), 750);
  };
  const scanHardwareBarcode = async (rawValue = hardwareBarcode) => {
    const barcode = normalizeHardwareBarcode(rawValue);
    setHardwareBarcode("");
    if (!isUsableHardwareBarcode(barcode)) {
      setScanStatus("Scanner input was too short. Please scan again.");
      setTimeout(() => hardwareInput.current?.focus(), 100);
      return;
    }
    setScanStatus(`Hardware scanner detected ${barcode}`);
    await scan({ data: barcode, type: "code128" } as BarcodeScanningResult);
    setTimeout(() => hardwareInput.current?.focus(), 850);
  };
  const update = async () => {
    if (!lastProduct || updating) return;
    const units = parsePositiveQuantity(quantity) || 1;
    setUpdating(true);
    const saved = await onUpdate(lastProduct, units);
    setUpdating(false);
    if (saved) {
      setSessionUnits((total) => total + units);
      setSessionItems((total) => total + 1);
      setScanStatus(
        `${lastProduct.name} saved · camera is ready for the next item`,
      );
      setLastProduct(null);
      setQuantity("1");
      setTimeout(() => setLocked(false), 400);
    }
  };
  const close = async () => {
    if (lastProduct && !updating) {
      const units = parsePositiveQuantity(quantity) || 1;
      setUpdating(true);
      const saved = await onUpdate(lastProduct, units);
      setUpdating(false);
      if (!saved) return;
    }
    onClose();
  };
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={close}>
      <SafeAreaView style={s.scannerPage}>
        <View style={scanUi.hardwareCard}>
          <View style={{ flex: 1 }}>
            <Text style={scanUi.hardwareTitle}>USB / Bluetooth scanner ready</Text>
            <Text style={scanUi.hardwareHint}>Keyboard-mode scanners work automatically. Configure the scanner to send Enter after every barcode.</Text>
          </View>
          <TextInput
            ref={hardwareInput}
            value={hardwareBarcode}
            onChangeText={(value) => {
              setHardwareBarcode(value);
              if (/[\r\n\t]/.test(value)) void scanHardwareBarcode(value);
            }}
            onSubmitEditing={() => void scanHardwareBarcode()}
            autoFocus
            autoCapitalize="none"
            autoCorrect={false}
            blurOnSubmit={false}
            showSoftInputOnFocus={false}
            placeholder="Scan now"
            placeholderTextColor="#8EA2C5"
            style={scanUi.hardwareInput}
          />
        </View>
        {!permission ? (
          <ActivityIndicator color="#fff" />
        ) : !permission.granted ? (
          <ScrollView
            style={layoutUi.permissionScroll}
            contentContainerStyle={s.permissionCard}
          >
            <Text style={s.scannerTitle}>Camera permission needed</Text>
            <Text style={s.scannerHelp}>
              Stoqenta uses the camera only while you scan a product barcode.
            </Text>
            <Button text="Allow camera" onPress={requestPermission} />
            <Pressable onPress={close}>
              <Text style={s.scannerCancel}>Cancel</Text>
            </Pressable>
          </ScrollView>
        ) : (
          <View style={s.camera}>
            <CameraView
              style={StyleSheet.absoluteFill}
              facing="back"
              barcodeScannerSettings={{
                barcodeTypes: [
                  "ean13",
                  "ean8",
                  "upc_a",
                  "upc_e",
                  "code128",
                  "code39",
                  "code93",
                  "itf14",
                  "codabar",
                  "qr",
                ],
              }}
              onBarcodeScanned={locked || updating ? undefined : scan}
            />
            <ScrollView
              style={s.scannerOverlay}
              contentContainerStyle={layoutUi.scannerContent}
              keyboardShouldPersistTaps="handled"
              keyboardDismissMode="on-drag"
            >
              <View style={s.scannerHeader}>
                <View>
                  <Text style={s.scannerTitle}>
                    {movementType === "stock_in"
                      ? "Continuous Stock In"
                      : "Continuous Stock Out"}
                  </Text>
                  <Text style={s.scannerHelp}>
                    Same barcode increases quantity. A different barcode saves
                    this item and starts the next.
                  </Text>
                </View>
                <Pressable style={s.closeScanner} onPress={close}>
                  <Text style={s.closeScannerText}>×</Text>
                </Pressable>
              </View>
              <View style={scanUi.quantityCard}>
                <Text style={scanUi.quantityLabel}>
                  {lastProduct
                    ? `${lastProduct.name.toUpperCase()} · PENDING QUANTITY`
                    : "QUANTITY FOR THE NEXT PRODUCT"}
                </Text>
                <TextInput
                  value={quantity}
                  onChangeText={(value) =>
                    setQuantity(sanitizeDecimalInput(value))
                  }
                  keyboardType="decimal-pad"
                  selectTextOnFocus
                  style={scanUi.quantityInput}
                />
                <Text style={scanUi.quantityHint}>
                  {lastProduct
                    ? "Change the number manually or scan the same item again to add one."
                    : "The first scan starts at quantity 1."}
                </Text>
              </View>
              <View style={[s.scanFrame, locked && scanUi.frameLocked]}>
                {locked && <ActivityIndicator size="large" color="#61E6C3" />}
              </View>
              <View style={scanUi.statusBar}>
                <Text style={scanUi.statusText}>{scanStatus}</Text>
              </View>
              {lastProduct ? (
                <View>
                  <View style={scanUi.success}>
                    <Text style={scanUi.successCheck}>✓</Text>
                    <View style={{ flex: 1 }}>
                      <Text style={scanUi.successName}>{lastProduct.name}</Text>
                      <Text style={scanUi.successMeta}>
                        Pending {quantity || "1"} {unitLabel(lastProduct.unit)} · camera remains active
                      </Text>
                    </View>
                  </View>
                  <Button
                    text={updating ? "Saving…" : "Save now & continue scanning"}
                    onPress={update}
                    disabled={updating}
                  />
                </View>
              ) : (
                <Text style={s.scannerFooter}>
                  Keep the barcode inside the frame. You do not need to press
                  Update between products.
                </Text>
              )}
              <Text style={scanUi.sessionText}>
                Saved this session: {sessionItems} products · {sessionUnits}{" "}
                quantity
              </Text>
            </ScrollView>
          </View>
        )}
      </SafeAreaView>
    </Modal>
  );
}

function Guide({
  step,
  onNext,
  onSkip,
}: {
  step: number;
  onNext: () => void;
  onSkip: () => void;
}) {
  const content = [
    [
      "Choose an action",
      "Use Stock In when receiving inventory and Stock Out when products leave the store.",
    ],
    [
      "Scan with confidence",
      "Set units per scan. Each successful beep records that quantity and immediately shows the product name.",
    ],
    [
      "Review balances",
      "Pull down to refresh and check low-stock warnings after each movement.",
    ],
  ][step - 1] ?? ["Welcome", "Follow the guided steps to manage inventory."];
  return (
    <View style={s.guideShade}>
      <View style={s.guide}>
        <Text style={s.kicker}>STEP {step} OF 3</Text>
        <Text style={s.panelTitle}>{content[0]}</Text>
        <Text style={s.copy}>{content[1]}</Text>
        <View style={s.rowBetween}>
          <Pressable onPress={onSkip}>
            <Text style={s.mutedButton}>Skip</Text>
          </Pressable>
          <Button text={step === 3 ? "Finish" : "Next"} onPress={onNext} />
        </View>
      </View>
    </View>
  );
}
function Metric({
  label,
  value,
  hint,
  attention = false,
}: {
  label: string;
  value: string | number;
  hint: string;
  attention?: boolean;
}) {
  return (
    <View style={[s.metric, attention && metricUi.attention]}>
      <Text style={s.metricLabel}>{label}</Text>
      <Text style={[s.metricValue, attention && metricUi.attentionValue]}>
        {value}
      </Text>
      <Text style={metricUi.hint}>{hint}</Text>
    </View>
  );
}
function Field({ label, ...props }: TextInputProps & { label: string }) {
  return (
    <View>
      <Text style={s.label}>{label}</Text>
      <TextInput {...props} style={s.input} placeholderTextColor="#98A2B3" />
    </View>
  );
}
function DateField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  const [open, setOpen] = useState(false);
  const [month, setMonth] = useState(() => {
    const selected = /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T12:00:00`) : new Date();
    return new Date(selected.getFullYear(), selected.getMonth(), 1);
  });
  const firstDay = month.getDay();
  const count = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
  const days = Array.from({ length: firstDay + count }, (_, i) => i < firstDay ? 0 : i - firstDay + 1);
  const monthLabel = month.toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
  return <View>
    <Text style={s.label}>{label}</Text>
    <Pressable accessibilityRole="button" accessibilityLabel={`${label}: ${value || 'choose date'}`} onPress={() => setOpen(!open)} style={calendarUi.trigger}>
      <Text style={calendarUi.triggerText}>{value || 'Choose a date'}  📅</Text>
    </Pressable>
    {open && <View style={calendarUi.panel}>
      <View style={calendarUi.heading}>
        <Pressable accessibilityRole="button" accessibilityLabel="Previous month" onPress={() => setMonth(new Date(month.getFullYear(), month.getMonth() - 1, 1))} style={calendarUi.arrow}><Text style={calendarUi.arrowText}>‹</Text></Pressable>
        <Text style={calendarUi.month}>{monthLabel}</Text>
        <Pressable accessibilityRole="button" accessibilityLabel="Next month" onPress={() => setMonth(new Date(month.getFullYear(), month.getMonth() + 1, 1))} style={calendarUi.arrow}><Text style={calendarUi.arrowText}>›</Text></Pressable>
      </View>
      <View style={calendarUi.grid}>{['S','M','T','W','T','F','S'].map((day, i) => <Text key={i} style={calendarUi.weekday}>{day}</Text>)}
        {days.map((day, i) => {
          const iso = `${month.getFullYear()}-${String(month.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
          return day ? <Pressable key={i} accessibilityRole="button" accessibilityLabel={`${day} ${monthLabel}`} onPress={() => { onChange(iso); setOpen(false); }} style={[calendarUi.day, value === iso && calendarUi.selected]}><Text style={[calendarUi.dayText, value === iso && calendarUi.selectedText]}>{day}</Text></Pressable> : <View key={i} style={calendarUi.day} />;
        })}
      </View>
      <Pressable accessibilityRole="button" onPress={() => { onChange(''); setOpen(false); }}><Text style={calendarUi.clear}>Clear date</Text></Pressable>
    </View>}
  </View>;
}
const calendarUi = StyleSheet.create({
  trigger: { borderWidth: 1, borderColor: '#D7E4FF', borderRadius: 12, padding: 16, backgroundColor: '#FFFFFF' },
  triggerText: { color: '#14264A', fontSize: 16, fontWeight: '700' },
  panel: { marginTop: 8, padding: 12, borderRadius: 14, backgroundColor: '#F4F7FF', borderWidth: 1, borderColor: '#D7E4FF' },
  heading: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  month: { color: '#071B3D', fontSize: 16, fontWeight: '800' },
  arrow: { paddingHorizontal: 14, paddingVertical: 4 }, arrowText: { color: '#1458D4', fontSize: 28 },
  grid: { flexDirection: 'row', flexWrap: 'wrap' }, weekday: { width: '14.2857%', textAlign: 'center', color: '#526079', fontWeight: '700', paddingVertical: 7 },
  day: { width: '14.2857%', height: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 10 },
  dayText: { color: '#14264A', fontSize: 15 }, selected: { backgroundColor: '#1458D4' }, selectedText: { color: '#FFFFFF', fontWeight: '800' },
  clear: { color: '#1458D4', fontWeight: '800', padding: 10, textAlign: 'center' },
});
function PasswordField({
  label,
  value,
  onChangeText,
  visible,
  onToggle,
}: {
  label: string;
  value: string;
  onChangeText: (value: string) => void;
  visible: boolean;
  onToggle: () => void;
}) {
  return (
    <View>
      <Text style={s.label}>{label}</Text>
      <View style={s.passwordWrap}>
        <TextInput
          value={value}
          onChangeText={onChangeText}
          secureTextEntry={!visible}
          autoCapitalize="none"
          autoCorrect={false}
          style={s.passwordInput}
          placeholderTextColor="#98A2B3"
        />
        <Pressable
          onPress={onToggle}
          accessibilityRole="button"
          accessibilityLabel={visible ? "Hide password" : "Show password"}
          style={s.passwordToggle}
        >
          <Text style={s.passwordToggleText}>{visible ? "Hide" : "Show"}</Text>
        </Pressable>
      </View>
    </View>
  );
}
function Chip({
  text,
  active,
  onPress,
}: {
  text: string;
  active: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable style={[s.chip, active && s.chipActive]} onPress={onPress}>
      <Text style={active ? s.chipTextActive : s.chipText}>{text}</Text>
    </Pressable>
  );
}
function Button({
  text,
  onPress,
  disabled = false,
}: {
  text: string;
  onPress: () => void;
  disabled?: boolean;
}) {
  return (
    <Pressable
      disabled={disabled}
      onPress={onPress}
      style={[s.button, disabled && s.buttonDisabled]}
    >
      <Text style={[s.buttonText, disabled && s.buttonTextDisabled]}>{text} →</Text>
    </Pressable>
  );
}

const setupUi = StyleSheet.create({
  page: { flexGrow: 1, justifyContent: "center", padding: 28, paddingBottom: 70 },
  kicker: { marginTop: 20, color: "#2563EB", fontSize: 10, fontWeight: "900", letterSpacing: 1.5 },
  title: { marginTop: 8, color: "#07162F", fontSize: 32, lineHeight: 38, fontWeight: "900", letterSpacing: -1 },
  copy: { marginTop: 10, marginBottom: 12, color: "#667085", fontSize: 14, lineHeight: 22 },
  note: { marginTop: 14, color: "#087A62", fontSize: 11, lineHeight: 17, fontWeight: "700", textAlign: "center" },
});

const layoutUi = StyleSheet.create({
  modalScroll: { width: "100%", maxHeight: "90%" },
  successScroll: { width: "100%", maxHeight: "92%" },
  permissionScroll: { width: "100%", maxHeight: "90%" },
  scannerContent: { flexGrow: 1, paddingBottom: 80 },
});
const sessionUi = StyleSheet.create({
  loading: {
    flex: 1,
    alignItems: "center",
    justifyContent: "center",
    gap: 18,
    padding: 30,
  },
  loadingText: { fontSize: 13, color: "#667085", fontWeight: "700" },
});
const billingUi = StyleSheet.create({
  card: {
    padding: 20,
    borderRadius: 24,
    backgroundColor: "#071D43",
    borderWidth: 1,
    borderColor: "#173968",
  },
  row: { flexDirection: "row", alignItems: "flex-start" },
  copy: { flex: 1, paddingRight: 10 },
  kicker: {
    fontSize: 9,
    color: "#61E6C3",
    fontWeight: "900",
    letterSpacing: 1.3,
  },
  title: {
    fontSize: 20,
    lineHeight: 26,
    color: "#fff",
    fontWeight: "900",
    marginTop: 6,
  },
  text: { fontSize: 11, lineHeight: 17, color: "#BFD0EA", marginTop: 7 },
  price: { alignItems: "flex-end" },
  priceValue: { fontSize: 20, color: "#fff", fontWeight: "900" },
  priceUnit: { fontSize: 9, color: "#AFC3E2", fontWeight: "700" },
  yearlyPrice: { fontSize: 9, color: "#61E6C3", fontWeight: "900", marginTop: 4 },
  cycleRow: {
    flexDirection: "row",
    gap: 8,
    marginTop: 14,
    padding: 4,
    borderRadius: 14,
    backgroundColor: "#0B2A59",
    borderWidth: 1,
    borderColor: "#214A7C",
  },
  cycleButton: {
    flex: 1,
    minHeight: 38,
    alignItems: "center",
    justifyContent: "center",
    borderRadius: 11,
    paddingHorizontal: 8,
  },
  cycleButtonActive: { backgroundColor: "#FFFFFF" },
  cycleText: { fontSize: 10, color: "#BFD0EA", fontWeight: "900", textAlign: "center" },
  cycleTextActive: { color: "#071D43" },
  button: {
    minHeight: 45,
    alignItems: "center",
    justifyContent: "center",
    borderRadius: 13,
    backgroundColor: "#2563EB",
    marginTop: 16,
    paddingHorizontal: 14,
    paddingVertical: 10,
  },
  buttonDisabled: {
    backgroundColor: "#DBEAFE",
    borderWidth: 1,
    borderColor: "#93C5FD",
  },
  buttonText: { fontSize: 12, color: "#fff", fontWeight: "900", textAlign: "center", lineHeight: 16 },
  buttonTextDisabled: { color: "#0F3B8F", fontWeight: "900" },
  note: { fontSize: 9, color: "#8FA8CD", textAlign: "center", marginTop: 9 },
});
const actionUi = StyleSheet.create({
  quickHint: { fontSize: 10, lineHeight: 14, color: "#C7D8F2", marginTop: 4 },
  prompt: {
    flexDirection: "row",
    alignItems: "center",
    padding: 16,
    borderRadius: 18,
    backgroundColor: "#fff",
    borderWidth: 1,
    borderColor: "#D8E0EC",
  },
  promptIcon: {
    width: 38,
    height: 38,
    borderRadius: 13,
    backgroundColor: "#E7F0FF",
    color: "#2563EB",
    fontSize: 24,
    fontWeight: "900",
    textAlign: "center",
    lineHeight: 38,
  },
  promptCopy: { flex: 1, marginLeft: 12 },
  promptTitle: { fontSize: 14, color: "#18233A", fontWeight: "900" },
  promptText: { fontSize: 11, lineHeight: 16, color: "#667085", marginTop: 3 },
  formHeader: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    marginBottom: 16,
  },
  backButton: { paddingVertical: 8, paddingRight: 8 },
  backText: { fontSize: 11, color: "#667085", fontWeight: "800" },
  switchButton: {
    paddingVertical: 8,
    paddingHorizontal: 10,
    borderRadius: 999,
    backgroundColor: "#E7F0FF",
  },
  switchText: { fontSize: 10, color: "#2563EB", fontWeight: "900" },
  formHelp: { fontSize: 12, lineHeight: 18, color: "#667085", marginTop: 7 },
  manualCard: {
    marginTop: 18,
    padding: 14,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: "#BFDBFE",
    backgroundColor: "#F5F9FF",
  },
  manualTitle: { color: "#102A56", fontSize: 15, fontWeight: "900" },
  manualText: { color: "#667085", fontSize: 12, lineHeight: 18, marginTop: 5 },
});
const newProductUi = StyleSheet.create({
  quantityNotice: {
    padding: 13,
    borderRadius: 13,
    backgroundColor: "#E8FBF5",
    borderWidth: 1,
    borderColor: "#B8E9DA",
    marginTop: 10,
  },
  quantityNoticeTitle: {
    fontSize: 9,
    color: "#087A62",
    fontWeight: "900",
    letterSpacing: 0.8,
  },
  quantityNoticeText: {
    fontSize: 11,
    lineHeight: 17,
    color: "#286B5D",
    fontWeight: "700",
    marginTop: 4,
  },
});
const metricUi = StyleSheet.create({
  hint: { fontSize: 9, lineHeight: 13, color: "#7B8799", marginTop: 5 },
  attention: { borderColor: "#F4B7B7", backgroundColor: "#FFF7F7" },
  attentionValue: { color: "#C43232" },
});
const inventoryUi = StyleSheet.create({
  headingCopy: { flex: 1, paddingRight: 10 },
  productCopy: { flex: 1, minWidth: 0, paddingRight: 14 },
  balance: { width: 105, alignItems: "flex-end", flexShrink: 0 },
});
const ledgerUi = StyleSheet.create({
  filterLabel: {
    fontSize: 9,
    color: "#667085",
    fontWeight: "900",
    letterSpacing: 1,
    marginTop: 13,
    marginBottom: 7,
  },
  filterRow: { flexDirection: "row", flexWrap: "wrap" },
  productFilters: { paddingRight: 8 },
  resultBar: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    paddingVertical: 10,
  },
  resultText: { fontSize: 10, color: "#475467", fontWeight: "800" },
  scrollHint: { fontSize: 10, color: "#2563EB", fontWeight: "800" },
  listViewport: {
    height: 520,
    borderWidth: 1,
    borderColor: "#D8E0EC",
    borderRadius: 18,
    backgroundColor: "#EEF2F8",
  },
  listContent: { padding: 10, paddingBottom: 20 },
  entry: {
    padding: 15,
    borderRadius: 16,
    backgroundColor: "#F7F9FC",
    borderWidth: 1,
    borderColor: "#E1E7F1",
    marginBottom: 10,
  },
  topRow: { flexDirection: "row", alignItems: "flex-start" },
  productCopy: { flex: 1, minWidth: 0, paddingRight: 10 },
  product: {
    fontSize: 15,
    lineHeight: 20,
    color: "#18233A",
    fontWeight: "900",
    flexShrink: 1,
  },
  date: { fontSize: 10, color: "#7B8799", fontWeight: "700", marginTop: 4 },
  typeBadge: {
    paddingVertical: 6,
    paddingHorizontal: 8,
    borderRadius: 999,
    flexShrink: 0,
  },
  inBadge: { backgroundColor: "#E8FBF5" },
  outBadge: { backgroundColor: "#FFF0F0" },
  typeText: { fontSize: 8, fontWeight: "900", letterSpacing: 0.6 },
  inText: { color: "#087A62" },
  outText: { color: "#C43232" },
  values: { flexDirection: "row", gap: 9, marginTop: 13 },
  valueCell: {
    flex: 1,
    padding: 11,
    borderRadius: 12,
    backgroundColor: "#fff",
    borderWidth: 1,
    borderColor: "#E5EAF2",
  },
  valueLabel: {
    fontSize: 8,
    color: "#98A2B3",
    fontWeight: "900",
    letterSpacing: 0.7,
  },
  change: { fontSize: 18, fontWeight: "900", marginTop: 5 },
  balance: { fontSize: 18, color: "#07162F", fontWeight: "900", marginTop: 5 },
  reason: { fontSize: 10, lineHeight: 15, color: "#667085", marginTop: 10 },
  empty: {
    height: 480,
    alignItems: "center",
    justifyContent: "center",
    padding: 25,
  },
  emptyText: {
    fontSize: 12,
    lineHeight: 18,
    color: "#667085",
    fontWeight: "700",
    textAlign: "center",
  },
  footnote: {
    fontSize: 10,
    lineHeight: 15,
    color: "#98A2B3",
    textAlign: "center",
    marginTop: 14,
  },
});
const historyUi = StyleSheet.create({
  explanation: {
    fontSize: 12,
    lineHeight: 18,
    color: "#667085",
    marginTop: 8,
    marginBottom: 6,
  },
  dayRow: {
    paddingVertical: 15,
    borderBottomWidth: 1,
    borderBottomColor: "#EDF0F5",
  },
  date: { fontSize: 15, color: "#18233A", fontWeight: "900", marginBottom: 11 },
  dayValues: { flexDirection: "row", gap: 10 },
  dayMetric: {
    flex: 1,
    padding: 11,
    borderRadius: 13,
    backgroundColor: "#F5F8FC",
  },
  dayLabel: {
    fontSize: 8,
    color: "#98A2B3",
    fontWeight: "900",
    letterSpacing: 0.9,
    marginBottom: 5,
  },
  stockIn: { color: "#087A62", fontSize: 17, fontWeight: "900" },
  stockOut: { color: "#C43232", fontSize: 17, fontWeight: "900" },
  suggestions: {
    borderRadius: 14,
    borderWidth: 1,
    borderColor: "#D8E0EC",
    overflow: "hidden",
    marginTop: 4,
  },
  suggestionLabel: {
    fontSize: 9,
    color: "#667085",
    fontWeight: "900",
    letterSpacing: 1.1,
    backgroundColor: "#F5F8FC",
    padding: 10,
  },
  suggestion: {
    padding: 12,
    borderTopWidth: 1,
    borderTopColor: "#EDF0F5",
    backgroundColor: "#fff",
  },
  suggestionActive: { backgroundColor: "#E7F0FF" },
  suggestionName: { color: "#18233A", fontSize: 14, fontWeight: "900" },
  suggestionMeta: { color: "#667085", fontSize: 11, marginTop: 3 },
});

const scanUi = StyleSheet.create({
  hardwareCard: { backgroundColor: "#102A56", borderBottomColor: "#31558E", borderBottomWidth: 1, paddingHorizontal: 16, paddingVertical: 12, flexDirection: "row", alignItems: "center", gap: 12 },
  hardwareTitle: { color: "#FFFFFF", fontSize: 13, fontWeight: "900" },
  hardwareHint: { color: "#BFD0EA", fontSize: 10, lineHeight: 14, marginTop: 3 },
  hardwareInput: { width: 92, minHeight: 42, borderRadius: 12, borderWidth: 1, borderColor: "#61E6C3", backgroundColor: "#07162F", color: "#FFFFFF", textAlign: "center", paddingHorizontal: 8, fontSize: 12, fontWeight: "800" },
  quantityCard: {
    marginTop: 18,
    backgroundColor: "rgba(2,12,31,.82)",
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.2)",
    borderRadius: 18,
    padding: 14,
  },
  quantityLabel: {
    fontSize: 9,
    color: "#61E6C3",
    fontWeight: "900",
    letterSpacing: 1.1,
  },
  quantityInput: {
    height: 48,
    marginTop: 8,
    borderRadius: 12,
    backgroundColor: "#fff",
    color: "#07162F",
    fontSize: 24,
    fontWeight: "900",
    textAlign: "center",
  },
  quantityHint: {
    fontSize: 11,
    lineHeight: 17,
    color: "#D9E5F7",
    marginTop: 8,
  },
  frameLocked: {
    borderColor: "#fff",
    backgroundColor: "rgba(11,191,145,.18)",
    alignItems: "center",
    justifyContent: "center",
  },
  statusBar: {
    paddingVertical: 9,
    paddingHorizontal: 12,
    borderRadius: 12,
    backgroundColor: "rgba(2,12,31,.78)",
    marginTop: 12,
  },
  statusText: {
    color: "#fff",
    fontSize: 11,
    lineHeight: 16,
    fontWeight: "800",
    textAlign: "center",
  },
  success: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#E8FBF5",
    borderRadius: 16,
    padding: 14,
    marginTop: 12,
  },
  successCheck: {
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: "#0BBF91",
    color: "#fff",
    fontSize: 22,
    fontWeight: "900",
    textAlign: "center",
    lineHeight: 34,
    marginRight: 11,
  },
  successName: { fontSize: 16, color: "#075E4C", fontWeight: "900" },
  successMeta: {
    fontSize: 11,
    color: "#087A62",
    fontWeight: "700",
    marginTop: 3,
  },
  sessionText: {
    color: "#D9E5F7",
    fontSize: 11,
    fontWeight: "800",
    textAlign: "center",
    marginTop: 18,
  },
});

const summaryUi = StyleSheet.create({
  panel: {
    padding: 22,
    borderRadius: 24,
    backgroundColor: "#071D43",
    overflow: "hidden",
  },
  kicker: {
    fontSize: 9,
    color: "#61E6C3",
    fontWeight: "900",
    letterSpacing: 1.5,
  },
  title: { fontSize: 22, color: "#fff", fontWeight: "900", marginTop: 6 },
  intro: { fontSize: 11, lineHeight: 17, color: "#BFD0EA", marginTop: 8 },
  grid: { flexDirection: "row", gap: 8, marginTop: 18 },
  tile: {
    flex: 1,
    minHeight: 124,
    borderRadius: 16,
    padding: 12,
    backgroundColor: "rgba(255,255,255,.09)",
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.12)",
  },
  tileLabel: {
    fontSize: 8,
    color: "#BFD0EA",
    fontWeight: "900",
    letterSpacing: 0.8,
  },
  remaining: { fontSize: 24, color: "#fff", fontWeight: "900", marginTop: 10 },
  inValue: { fontSize: 21, color: "#61E6C3", fontWeight: "900", marginTop: 10 },
  outValue: {
    fontSize: 21,
    color: "#FF9B9B",
    fontWeight: "900",
    marginTop: 10,
  },
  tileHint: { fontSize: 9, lineHeight: 13, color: "#BFD0EA", marginTop: 4 },
  note: { fontSize: 10, lineHeight: 16, color: "#BFD0EA", marginTop: 14 },
});

const advisorUi = StyleSheet.create({
  panel: {
    padding: 22,
    borderRadius: 24,
    backgroundColor: "#091B3E",
    overflow: "hidden",
  },
  heading: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
  },
  kicker: {
    fontSize: 9,
    color: "#61E6C3",
    fontWeight: "900",
    letterSpacing: 1.4,
  },
  title: { fontSize: 23, color: "#fff", fontWeight: "900", marginTop: 5 },
  live: {
    paddingVertical: 6,
    paddingHorizontal: 9,
    borderRadius: 999,
    backgroundColor: "rgba(97,230,195,.12)",
  },
  liveText: { fontSize: 9, color: "#61E6C3", fontWeight: "900" },
  copy: { fontSize: 12, lineHeight: 19, color: "#BFD0EA", marginTop: 9 },
  morning: {
    flexDirection: "row",
    alignItems: "center",
    padding: 13,
    borderRadius: 16,
    backgroundColor: "rgba(255,190,64,.12)",
    borderWidth: 1,
    borderColor: "rgba(255,190,64,.22)",
    marginTop: 14,
  },
  morningIcon: { fontSize: 23, color: "#FFC45C" },
  morningCopy: { flex: 1, marginLeft: 11 },
  morningTitle: { fontSize: 12, color: "#fff", fontWeight: "900" },
  morningText: { fontSize: 9, lineHeight: 14, color: "#BFD0EA", marginTop: 3 },
  stats: { flexDirection: "row", gap: 9, marginVertical: 16 },
  stat: {
    flex: 1,
    minHeight: 105,
    padding: 13,
    borderRadius: 15,
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.12)",
    backgroundColor: "rgba(255,255,255,.07)",
  },
  statValue: { fontSize: 16, color: "#fff", fontWeight: "900" },
  statLabel: {
    fontSize: 8,
    color: "#AFC3E2",
    fontWeight: "900",
    letterSpacing: 0.8,
    marginTop: 7,
  },
  statHint: { fontSize: 9, lineHeight: 13, color: "#8FA8CD", marginTop: 5 },
  notice: {
    flexDirection: "row",
    alignItems: "center",
    padding: 13,
    borderRadius: 16,
    backgroundColor: "#fff",
    marginTop: 9,
  },
  noticeIcon: {
    width: 38,
    height: 38,
    borderRadius: 13,
    alignItems: "center",
    justifyContent: "center",
  },
  urgent: { backgroundColor: "#D04444" },
  warning: { backgroundColor: "#E18A00" },
  good: { backgroundColor: "#00A67F" },
  info: { backgroundColor: "#2563EB" },
  noticeSymbol: { fontSize: 17, color: "#fff", fontWeight: "900" },
  noticeCopy: { flex: 1, marginLeft: 12 },
  noticeTitle: { fontSize: 13, color: "#15213A", fontWeight: "900" },
  noticeText: { fontSize: 10, lineHeight: 15, color: "#697386", marginTop: 3 },
  empty: {
    padding: 15,
    borderRadius: 15,
    backgroundColor: "rgba(255,255,255,.08)",
  },
  emptyText: { fontSize: 11, lineHeight: 17, color: "#BFD0EA" },
});

const stockSuccess = StyleSheet.create({
  shade: {
    flex: 1,
    backgroundColor: "rgba(2,12,31,.86)",
    justifyContent: "center",
    padding: 20,
  },
  card: {
    overflow: "hidden",
    backgroundColor: "#fff",
    borderRadius: 30,
    padding: 26,
    shadowColor: "#000",
    shadowOpacity: 0.32,
    shadowRadius: 30,
    elevation: 20,
  },
  orb: {
    position: "absolute",
    width: 240,
    height: 240,
    borderRadius: 120,
    top: -145,
    right: -85,
  },
  orbIn: { backgroundColor: "#DDFBF2" },
  orbOut: { backgroundColor: "#E8EEFF" },
  mark: {
    width: 68,
    height: 68,
    borderRadius: 23,
    alignItems: "center",
    justifyContent: "center",
    marginBottom: 20,
    shadowOpacity: 0.32,
    shadowRadius: 17,
    elevation: 7,
  },
  markIn: { backgroundColor: "#0BBF91", shadowColor: "#0BBF91" },
  markOut: { backgroundColor: "#2563EB", shadowColor: "#2563EB" },
  check: { color: "#fff", fontSize: 37, fontWeight: "900" },
  kicker: {
    fontSize: 10,
    color: "#2563EB",
    fontWeight: "900",
    letterSpacing: 1.7,
  },
  title: {
    fontSize: 29,
    lineHeight: 35,
    fontWeight: "900",
    letterSpacing: -1,
    color: "#07162F",
    marginTop: 7,
  },
  copy: { fontSize: 14, lineHeight: 22, color: "#667085", marginTop: 10 },
  receipt: {
    borderRadius: 20,
    backgroundColor: "#F5F8FC",
    borderWidth: 1,
    borderColor: "#E1E7F1",
    padding: 17,
    marginTop: 21,
  },
  productRow: { flexDirection: "row", alignItems: "center" },
  productIcon: {
    width: 46,
    height: 46,
    borderRadius: 15,
    backgroundColor: "#E7F0FF",
    alignItems: "center",
    justifyContent: "center",
  },
  productIconText: { fontSize: 20, color: "#2563EB", fontWeight: "900" },
  productCopy: { flex: 1, marginLeft: 13 },
  label: {
    fontSize: 9,
    color: "#98A2B3",
    fontWeight: "900",
    letterSpacing: 1.2,
  },
  product: { fontSize: 17, color: "#18233A", fontWeight: "900", marginTop: 3 },
  divider: { height: 1, backgroundColor: "#DDE4EE", marginVertical: 16 },
  stats: { flexDirection: "row", justifyContent: "space-between" },
  value: { fontSize: 15, fontWeight: "900", marginTop: 5 },
  positive: { color: "#087A62" },
  negative: { color: "#C43232" },
  quantity: {
    fontSize: 22,
    color: "#07162F",
    fontWeight: "900",
    marginTop: 2,
    textAlign: "right",
  },
  badge: {
    alignSelf: "flex-start",
    backgroundColor: "#E8FBF5",
    borderRadius: 999,
    paddingVertical: 8,
    paddingHorizontal: 12,
    marginTop: 16,
  },
  badgeText: { fontSize: 11, color: "#087A62", fontWeight: "800" },
  footnote: {
    fontSize: 10,
    color: "#98A2B3",
    fontWeight: "700",
    textAlign: "center",
    marginTop: 14,
  },
});

const otp = StyleSheet.create({
  icon: {
    width: 54,
    height: 54,
    borderRadius: 18,
    backgroundColor: "#E7F0FF",
    alignItems: "center",
    justifyContent: "center",
    marginBottom: 18,
  },
  iconText: { fontSize: 25, color: "#2563EB" },
  email: { fontWeight: "800", color: "#18233A" },
  devCode: {
    backgroundColor: "#F0FDF8",
    borderWidth: 1,
    borderColor: "#A7E8D5",
    borderRadius: 14,
    padding: 14,
    marginTop: 18,
    alignItems: "center",
  },
  devCodeLabel: {
    fontSize: 9,
    color: "#087A62",
    fontWeight: "900",
    letterSpacing: 1,
  },
  devCodeValue: {
    fontSize: 27,
    color: "#087A62",
    fontWeight: "900",
    letterSpacing: 8,
    marginTop: 7,
  },
  input: {
    height: 64,
    borderWidth: 2,
    borderColor: "#B9D3FF",
    borderRadius: 16,
    backgroundColor: "#F8FAFD",
    fontSize: 28,
    fontWeight: "900",
    letterSpacing: 12,
    textAlign: "center",
    color: "#07162F",
    marginTop: 16,
    paddingLeft: 12,
  },
  actions: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    marginTop: 18,
  },
  cancel: { color: "#667085", fontWeight: "700" },
});

const workspaceUi = StyleSheet.create({
  languagePicker: { marginTop: 10, padding: 12, borderRadius: 14, backgroundColor: "#F5F8FF", borderWidth: 1, borderColor: "#D7E4FF" },
  languagePickerCompact: { width: "100%", marginTop: 16, marginBottom: 12 },
  languagePickerTitle: { color: "#071B3D", fontSize: 13, fontWeight: "900" },
  languagePickerRow: { flexDirection: "row", flexWrap: "wrap", gap: 8, marginTop: 9 },
  languageChip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, backgroundColor: "#FFFFFF", borderWidth: 1, borderColor: "#D7E4FF" },
  languageChipActive: { backgroundColor: "#1458D4", borderColor: "#1458D4" },
  languageChipText: { color: "#31517F", fontSize: 13, fontWeight: "800" },
  languageChipTextActive: { color: "#FFFFFF" },
  languagePickerHint: { color: "#526079", fontSize: 12, marginTop: 9 },
  bottomNav: { flexDirection: "row", backgroundColor: "#FFFFFF", borderTopWidth: 1, borderColor: "#DDE7F6", paddingHorizontal: 4, paddingTop: 6, paddingBottom: Platform.OS === "ios" ? 12 : 8 },
  bottomItem: { flex: 1, minHeight: 56, alignItems: "center", justifyContent: "center", borderRadius: 12 },
  bottomItemActive: { backgroundColor: "#EAF1FF" },
  bottomIcon: { color: "#526079", fontSize: 21, fontWeight: "800", lineHeight: 24 },
  bottomText: { color: "#526079", fontSize: 11, fontWeight: "700", marginTop: 2 },
  bottomTextActive: { color: "#1458D4" },
  choiceRow: { padding: 12, marginTop: 6, borderRadius: 12, backgroundColor: "#F5F8FF", borderWidth: 1, borderColor: "#D7E4FF" },
  choiceRowActive: { borderColor: "#1458D4", backgroundColor: "#EAF1FF" },
  choiceName: { color: "#071B3D", fontWeight: "800", fontSize: 15 },
  choiceDetail: { color: "#526079", fontSize: 12, marginTop: 2 },
  choiceSelected: { color: "#087A62", fontWeight: "800", marginTop: 8 },
  choiceHint: { color: "#526079", fontSize: 13, marginTop: 8 },
  wrapChoices: { flexDirection: "row", flexWrap: "wrap", gap: 6 },
  tabs: { gap: 8, paddingVertical: 4, paddingRight: 20 },
  tab: { paddingVertical: 10, paddingHorizontal: 15, borderRadius: 999, backgroundColor: "#EAF1FF", borderWidth: 1, borderColor: "#D7E4FF" },
  tabActive: { backgroundColor: "#1458D4", borderColor: "#1458D4" },
  tabText: { color: "#31517F", fontWeight: "800", fontSize: 13 },
  tabTextActive: { color: "#FFFFFF" },
  buttonRow: { flexDirection: "row", gap: 10, marginTop: 18 },
  primaryButton: { flex: 1, alignItems: "center", padding: 13, borderRadius: 14, backgroundColor: "#FFFFFF" },
  primaryText: { color: "#1458D4", fontWeight: "900" },
  secondaryButton: { flex: 1, alignItems: "center", padding: 13, borderRadius: 14, borderWidth: 1, borderColor: "rgba(255,255,255,.28)" },
  secondaryText: { color: "#FFFFFF", fontWeight: "900" },
  businessStats: { flexDirection: "row", gap: 8, marginTop: 18 },
  businessStat: { flex: 1, padding: 12, backgroundColor: "rgba(255,255,255,.08)", borderRadius: 14 },
  statNumber: { color: "#FFFFFF", fontSize: 20, fontWeight: "900" },
  statLabel: { color: "#B8C7E4", fontSize: 11, marginTop: 3 },
  sectionLabel: { color: "#95B7F7", fontWeight: "900", fontSize: 10, letterSpacing: 1, marginTop: 20, marginBottom: 8 },
  businessRow: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: "rgba(255,255,255,.13)" },
  businessCopy: { flex: 1, paddingRight: 12 },
  businessName: { color: "#FFFFFF", fontSize: 14, fontWeight: "800", flexShrink: 1 },
  businessMeta: { color: "#B8C7E4", fontSize: 12, lineHeight: 17, marginTop: 3, flexShrink: 1 },
  accountRow: { flexDirection: "row", justifyContent: "space-between", paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: "#E5EAF2" },
  accountName: { color: "#071B3D", fontWeight: "800" },
  accountMeta: { color: "#526079", fontSize: 12 },
  ownerAction: { marginTop: 14, alignItems: "center", padding: 13, borderRadius: 14, backgroundColor: "#1458D4" },
  ownerActionText: { color: "#FFFFFF", fontWeight: "900" },
  businessAmount: { color: "#FFCC80", fontSize: 15, fontWeight: "900" },
  paidAmount: { color: "#65E4C2" },
  modalFrame: { width: "100%", maxHeight: "90%", backgroundColor: "#FFFFFF", borderRadius: 24, overflow: "hidden" },
  modalBody: { flexShrink: 1 },
  modalCard: { padding: 20 },
  modalFooter: { paddingHorizontal: 20, paddingBottom: 20, paddingTop: 8, backgroundColor: "#FFFFFF" },
  modalHeading: { flexDirection: "row", justifyContent: "space-between", alignItems: "center" },
  close: { color: "#071B3D", fontSize: 32, lineHeight: 34, paddingHorizontal: 6 },
  modeRow: { flexDirection: "row", flexWrap: "wrap", gap: 8, marginTop: 18 },
  mode: { flexGrow: 1, flexBasis: "30%", minHeight: 52, padding: 8, alignItems: "center", justifyContent: "center", borderRadius: 12, borderWidth: 1, borderColor: "#D7E4FF" },
  modeActive: { backgroundColor: "#1458D4", borderColor: "#1458D4" },
  modeText: { color: "#31517F", fontWeight: "800", textAlign: "center", fontSize: 14 },
  modeTextActive: { color: "#FFFFFF" },
  settleLink: { color: "#1458D4", fontWeight: "900", marginTop: 8, fontSize: 12 },
});

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: "#F2F5FB", paddingTop: Platform.OS === "android" ? StatusBar.currentHeight ?? 0 : 0 },
  hero: { flex: 1, justifyContent: "center", padding: 30 },
  logo: { width: 82, height: 82, borderRadius: 24 },
  brand: { fontSize: 22, fontWeight: "800", color: "#07162F", marginTop: 18 },
  title: {
    fontSize: 38,
    lineHeight: 44,
    fontWeight: "800",
    letterSpacing: -1.5,
    color: "#07162F",
    marginTop: 20,
  },
  copy: { fontSize: 16, lineHeight: 25, color: "#667085", marginVertical: 18 },
  button: {
    backgroundColor: "#2563EB",
    borderRadius: 14,
    minHeight: 54,
    alignItems: "center",
    justifyContent: "center",
    marginTop: 18,
    paddingHorizontal: 20,
    paddingVertical: 12,
    shadowColor: "#2563EB",
    shadowOpacity: 0.22,
    shadowRadius: 16,
    elevation: 5,
  },
  buttonText: { color: "#fff", fontSize: 16, lineHeight: 21, fontWeight: "800", textAlign: "center" },
  buttonDisabled: {
    backgroundColor: "#DBEAFE",
    borderWidth: 1,
    borderColor: "#93C5FD",
    shadowOpacity: 0,
    elevation: 0,
  },
  buttonTextDisabled: { color: "#0F3B8F", fontWeight: "900" },
  link: {
    textAlign: "center",
    color: "#2563EB",
    fontWeight: "700",
    padding: 20,
  },
  formScroll: { flex: 1 },
  formPage: { padding: 25, paddingBottom: 120, gap: 14, flexGrow: 1 },
  back: { color: "#667085", fontWeight: "600", marginBottom: 14 },
  kicker: {
    fontSize: 11,
    letterSpacing: 1.5,
    color: "#2563EB",
    fontWeight: "800",
  },
  formTitle: {
    fontSize: 30,
    fontWeight: "800",
    letterSpacing: -1,
    color: "#07162F",
    marginBottom: 10,
  },
  googleButton: { minHeight: 56, borderRadius: 14, borderWidth: 1, borderColor: "#CBD5E1", backgroundColor: "#FFFFFF", flexDirection: "row", alignItems: "center", justifyContent: "center", gap: 10, marginTop: 18 },
  googleButtonDisabled: { opacity: 0.55 },
  googleButtonMark: { color: "#2563EB", fontSize: 20, fontWeight: "900" },
  googleButtonText: { color: "#0F1F3D", fontSize: 15, fontWeight: "900" },
  googleDivider: { color: "#667085", fontSize: 12, textAlign: "center", marginVertical: 14 },
  label: {
    fontSize: 13,
    fontWeight: "700",
    color: "#344054",
    marginTop: 14,
    marginBottom: 7,
  },
  input: {
    height: 50,
    borderWidth: 1,
    borderColor: "#D8E0EC",
    borderRadius: 12,
    backgroundColor: "#fff",
    paddingHorizontal: 14,
    fontSize: 15,
    color: "#07162F",
  },
  passwordWrap: {
    height: 50,
    borderWidth: 1,
    borderColor: "#D8E0EC",
    borderRadius: 12,
    backgroundColor: "#fff",
    flexDirection: "row",
    alignItems: "center",
  },
  passwordInput: {
    flex: 1,
    height: 48,
    paddingHorizontal: 14,
    fontSize: 15,
    color: "#07162F",
  },
  passwordToggle: {
    height: 48,
    justifyContent: "center",
    paddingHorizontal: 15,
  },
  passwordToggleText: { color: "#2563EB", fontWeight: "800", fontSize: 13 },
  passwordHint: { fontSize: 11, color: "#667085", marginTop: -8 },
  categoryList: { paddingVertical: 2 },
  categoryStatus: {
    height: 48,
    borderWidth: 1,
    borderColor: "#D8E0EC",
    borderRadius: 12,
    backgroundColor: "#fff",
    paddingHorizontal: 14,
    flexDirection: "row",
    alignItems: "center",
    gap: 10,
  },
  categoryStatusText: { color: "#667085", fontWeight: "600" },
  categoryError: {
    borderWidth: 1,
    borderColor: "#FDA29B",
    borderRadius: 12,
    backgroundColor: "#FFF4F2",
    padding: 13,
  },
  categoryErrorTitle: { color: "#B42318", fontWeight: "700" },
  categoryRetry: { color: "#2563EB", fontWeight: "700", marginTop: 3 },
  chip: {
    borderWidth: 1,
    borderColor: "#D8E0EC",
    backgroundColor: "#fff",
    borderRadius: 999,
    paddingVertical: 12,
    paddingHorizontal: 16,
    marginRight: 8,
    minHeight: 44,
    justifyContent: "center",
  },
  chipActive: { backgroundColor: "#2563EB", borderColor: "#2563EB" },
  chipText: { fontSize: 13, color: "#475467" },
  chipTextActive: { fontSize: 13, color: "#fff", fontWeight: "700" },
  dashboard: { padding: 18, paddingBottom: 50, gap: 14 },
  topbar: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    paddingVertical: 8,
  },
  business: { fontSize: 24, fontWeight: "800", color: "#07162F", marginTop: 4 },
  store: { color: "#667085", marginTop: 2 },
  help: {
    width: 42,
    height: 42,
    borderRadius: 14,
    backgroundColor: "#fff",
    borderWidth: 1,
    borderColor: "#E1E7F1",
    alignItems: "center",
    justifyContent: "center",
  },
  helpText: { color: "#2563EB", fontWeight: "800", fontSize: 18 },
  mobileHero: { padding: 24, borderRadius: 24, backgroundColor: "#082A63" },
  heroKicker: {
    color: "#6FE5FF",
    fontSize: 10,
    fontWeight: "800",
    letterSpacing: 1.5,
  },
  heroTitle: {
    color: "#fff",
    fontSize: 27,
    lineHeight: 34,
    fontWeight: "800",
    marginVertical: 10,
  },
  quickRow: { flexDirection: "row", gap: 10, marginTop: 8 },
  quick: {
    flex: 1,
    padding: 14,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: "rgba(255,255,255,.18)",
    backgroundColor: "rgba(255,255,255,.1)",
  },
  quickActive: { backgroundColor: "#2563EB", borderColor: "#5F8EFF" },
  quickSymbol: { fontSize: 25, color: "#7EF4D0" },
  quickText: { color: "#fff", fontWeight: "700", marginTop: 5 },
  metrics: { flexDirection: "row", gap: 9 },
  metric: {
    flex: 1,
    padding: 16,
    borderRadius: 17,
    backgroundColor: "#fff",
    borderWidth: 1,
    borderColor: "#E1E7F1",
  },
  metricLabel: { fontSize: 11, color: "#697386", fontWeight: "700" },
  metricValue: {
    fontSize: 27,
    color: "#07162F",
    fontWeight: "800",
    marginTop: 6,
  },
  panel: {
    padding: 20,
    borderRadius: 20,
    backgroundColor: "#fff",
    borderWidth: 1,
    borderColor: "#E1E7F1",
  },
  panelKicker: {
    fontSize: 10,
    color: "#2563EB",
    fontWeight: "800",
    letterSpacing: 1.3,
  },
  panelTitle: {
    fontSize: 21,
    color: "#07162F",
    fontWeight: "800",
    marginTop: 6,
  },
  scanButton: {
    marginTop: 16,
    borderRadius: 16,
    backgroundColor: "#ECF4FF",
    borderWidth: 1,
    borderColor: "#B9D3FF",
    padding: 14,
    flexDirection: "row",
    alignItems: "center",
  },
  scanIcon: { fontSize: 28, color: "#2563EB" },
  scanCopy: { flex: 1, marginLeft: 12 },
  scanTitle: { fontSize: 15, color: "#102A56", fontWeight: "800" },
  scanHint: { fontSize: 11, color: "#667085", marginTop: 3 },
  scanArrow: { fontSize: 30, color: "#2563EB" },
  or: {
    fontSize: 9,
    color: "#98A2B3",
    fontWeight: "800",
    letterSpacing: 1.2,
    textAlign: "center",
    marginTop: 17,
  },
  rowBetween: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
  },
  synced: { color: "#00866C", fontSize: 11, fontWeight: "800" },
  inventoryRow: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    paddingVertical: 14,
    borderBottomWidth: 1,
    borderBottomColor: "#EDF0F5",
  },
  productName: { fontWeight: "700", color: "#18233A" },
  productSku: { fontSize: 12, color: "#98A2B3", marginTop: 3 },
  qty: {
    fontSize: 18,
    fontWeight: "800",
    textAlign: "right",
    color: "#07162F",
  },
  status: { fontSize: 10, fontWeight: "700", color: "#00866C" },
  risk: { color: "#D04444" },
  logout: {
    textAlign: "center",
    padding: 20,
    color: "#697386",
    fontWeight: "700",
  },
  guideShade: {
    position: "absolute",
    inset: 0,
    backgroundColor: "rgba(2,12,31,.72)",
    justifyContent: "flex-end",
    padding: 18,
  },
  guide: {
    padding: 24,
    borderRadius: 22,
    backgroundColor: "#fff",
    marginBottom: 16,
  },
  mutedButton: { padding: 18, color: "#697386", fontWeight: "700" },
  scannerPage: {
    flex: 1,
    backgroundColor: "#020C1F",
    justifyContent: "center",
  },
  camera: { flex: 1 },
  scannerOverlay: {
    flex: 1,
    padding: 22,
    backgroundColor: "rgba(2,12,31,.25)",
  },
  scannerHeader: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    marginTop: 8,
  },
  scannerTitle: { fontSize: 24, color: "#fff", fontWeight: "800" },
  scannerHelp: { color: "#D9E5F7", fontSize: 14, lineHeight: 21, marginTop: 8 },
  closeScanner: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: "rgba(255,255,255,.18)",
    alignItems: "center",
    justifyContent: "center",
  },
  closeScannerText: { fontSize: 30, color: "#fff", lineHeight: 32 },
  scanFrame: {
    height: 220,
    borderWidth: 3,
    borderColor: "#61E6C3",
    borderRadius: 24,
    marginTop: "35%",
    backgroundColor: "rgba(255,255,255,.04)",
  },
  scannerFooter: {
    color: "#fff",
    fontWeight: "700",
    textAlign: "center",
    marginTop: 26,
  },
  scannerCancel: {
    color: "#fff",
    fontWeight: "700",
    textAlign: "center",
    padding: 20,
  },
  permissionCard: {
    margin: 24,
    padding: 24,
    borderRadius: 22,
    backgroundColor: "#102A56",
  },
  modalShade: {
    flex: 1,
    backgroundColor: "rgba(2,12,31,.72)",
    justifyContent: "flex-end",
    padding: 18,
  },
  modalCard: {
    backgroundColor: "#fff",
    borderRadius: 24,
    padding: 24,
    marginBottom: 12,
  },
  barcodeValue: {
    fontSize: 14,
    fontWeight: "800",
    color: "#2563EB",
    backgroundColor: "#ECF4FF",
    padding: 12,
    borderRadius: 10,
    marginTop: 12,
  },
  cancel: {
    textAlign: "center",
    padding: 18,
    color: "#667085",
    fontWeight: "700",
  },
  successShade: {
    flex: 1,
    backgroundColor: "rgba(2,12,31,.82)",
    justifyContent: "center",
    padding: 20,
  },
  successCard: {
    overflow: "hidden",
    backgroundColor: "#fff",
    borderRadius: 30,
    padding: 26,
    shadowColor: "#000",
    shadowOpacity: 0.3,
    shadowRadius: 28,
    elevation: 18,
  },
  successGlow: {
    position: "absolute",
    width: 210,
    height: 210,
    borderRadius: 105,
    backgroundColor: "#DFF9F2",
    top: -125,
    right: -70,
  },
  successMark: {
    width: 64,
    height: 64,
    borderRadius: 22,
    backgroundColor: "#0BBF91",
    alignItems: "center",
    justifyContent: "center",
    marginBottom: 20,
    shadowColor: "#0BBF91",
    shadowOpacity: 0.35,
    shadowRadius: 15,
    elevation: 6,
  },
  successCheck: { color: "#fff", fontSize: 35, fontWeight: "900" },
  successKicker: {
    fontSize: 10,
    color: "#2563EB",
    fontWeight: "900",
    letterSpacing: 1.6,
  },
  successTitle: {
    fontSize: 29,
    lineHeight: 35,
    fontWeight: "900",
    letterSpacing: -1,
    color: "#07162F",
    marginTop: 7,
  },
  successCopy: {
    fontSize: 14,
    lineHeight: 22,
    color: "#667085",
    marginTop: 10,
  },
  successDetails: {
    borderRadius: 18,
    backgroundColor: "#F5F8FC",
    borderWidth: 1,
    borderColor: "#E1E7F1",
    padding: 16,
    marginTop: 20,
  },
  successDetailRow: { flexDirection: "row", alignItems: "center" },
  successDetailIcon: {
    width: 38,
    height: 38,
    borderRadius: 12,
    backgroundColor: "#E7F0FF",
    alignItems: "center",
    justifyContent: "center",
    marginRight: 12,
  },
  successDetailSymbol: { color: "#2563EB", fontWeight: "900" },
  successDetailLabel: {
    fontSize: 9,
    color: "#98A2B3",
    fontWeight: "900",
    letterSpacing: 1.2,
  },
  successDetailValue: {
    fontSize: 15,
    color: "#18233A",
    fontWeight: "800",
    marginTop: 3,
  },
  successDivider: { height: 1, backgroundColor: "#E1E7F1", marginVertical: 13 },
  trialBadge: {
    alignSelf: "flex-start",
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#E8FBF5",
    borderRadius: 999,
    paddingVertical: 8,
    paddingHorizontal: 12,
    marginTop: 16,
  },
  trialDot: { color: "#0BBF91", fontSize: 10, marginRight: 7 },
  trialText: { fontSize: 12, color: "#087A62", fontWeight: "800" },
  successFootnote: {
    fontSize: 10,
    color: "#98A2B3",
    textAlign: "center",
    marginTop: 13,
  },
});
