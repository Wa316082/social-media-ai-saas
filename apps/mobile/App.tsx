import React, { useEffect, useState } from "react";
import {
  ActivityIndicator, FlatList, Pressable, SafeAreaView, ScrollView,
  StyleSheet, Text, TextInput, View
} from "react-native";
import * as SecureStore from "expo-secure-store";

/**
 * Socirova mobile foundation (Expo).
 * It uses the SAME Laravel APIs as Next.js; no client-side billing grants.
 * Configure EXPO_PUBLIC_API_URL to a device-reachable HTTPS URL in production.
 */
const API = (process.env.EXPO_PUBLIC_API_URL ?? "").replace(/\/$/, "");
const SESSION_KEY = "socirova_api_token";

type Workspace = { id: string; name: string; status: string };
type Post = { id: number; text: string | null; status: string; scheduled_at?: string };
type Account = { id: number; provider: string; name: string; status: string };

async function api<T>(path: string, method = "GET", payload?: unknown, token?: string): Promise<T> {
  if (!API) throw new Error("Configure EXPO_PUBLIC_API_URL");
  const response = await fetch(`${API}${path}`, {
    method,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    ...(payload === undefined ? {} : { body: JSON.stringify(payload) }),
  });
  const body: any = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.message || `Request failed (${response.status})`);
  return (body && body.success === true && "data" in body ? body.data : body) as T;
}

export default function App() {
  const [token, setToken] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [workspaces, setWorkspaces] = useState<Workspace[]>([]);
  const [selected, setSelected] = useState<string>("");
  const [tab, setTab] = useState<"home" | "calendar" | "accounts" | "billing">("home");
  const [rows, setRows] = useState<string[]>([]);

  useEffect(() => {
    void SecureStore.getItemAsync(SESSION_KEY)
      .then(setToken)
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    if (!token) return;
    api<Workspace[]>("/workspaces", "GET", undefined, token)
      .then((items) => {
        setWorkspaces(items);
        setSelected((current) => current || items[0]?.id || "");
      })
      .catch((err) => setError(err.message));
  }, [token]);

  useEffect(() => {
    if (!token || !selected) return;
    setError("");
    const load = async () => {
      try {
        if (tab === "home") {
          const result: any = await api(`/workspaces/${selected}/content/posts`, "GET", undefined, token);
          setRows((result.posts?.data ?? []).slice(0, 20).map((p: Post) =>
            `${p.status.toUpperCase()}  ${p.text || "(media post)"}`));
        }
        if (tab === "calendar") {
          const result: any = await api(`/workspaces/${selected}/content/posts`, "GET", undefined, token);
          setRows((result.posts?.data ?? []).filter((p: Post) => p.scheduled_at)
            .map((p: Post) => `${p.scheduled_at}  ${p.text || "(media post)"}`));
        }
        if (tab === "accounts") {
          const result: any = await api(`/workspaces/${selected}/social-accounts`, "GET", undefined, token);
          const items: Account[] = Array.isArray(result) ? result : result.accounts ?? [];
          setRows(items.map((a) => `${a.provider}: ${a.name} · ${a.status}`));
        }
        if (tab === "billing") {
          const result: any = await api(`/workspaces/${selected}/billing/subscription`, "GET", undefined, token);
          const sub = result.subscription ?? result.data ?? result;
          setRows([
            `Subscription status: ${sub?.status ?? "Not subscribed"}`,
            `Renewal / expiry: ${sub?.current_period_ends_at ?? "Not available"}`,
            "For payments, use the web billing portal.",
          ]);
        }
      } catch (err: any) {
        setError(err.message || "Unable to load");
        setRows([]);
      }
    };
    void load();
  }, [token, selected, tab]);

  async function login() {
    setError("");
    setLoading(true);
    try {
      const result: any = await api("/auth/login", "POST", { email, password });
      if (!result.token) throw new Error("No login token was returned");
      await SecureStore.setItemAsync(SESSION_KEY, result.token);
      setToken(result.token);
      setPassword("");
    } catch (err: any) {
      setError(err.message || "Login failed");
    } finally {
      setLoading(false);
    }
  }

  async function logout() {
    try {
      if (token) await api("/auth/logout", "POST", {}, token);
    } catch { /* Revocation may fail when offline; remove local token regardless. */ }
    await SecureStore.deleteItemAsync(SESSION_KEY);
    setToken(null); setWorkspaces([]); setSelected(""); setRows([]);
  }

  if (loading) return <SafeAreaView style={styles.root}><ActivityIndicator size="large" /></SafeAreaView>;

  if (!token) return (
    <SafeAreaView style={styles.root}>
      <Text style={styles.title}>Socirova</Text>
      <Text style={styles.subtitle}>Sign in to your workspace</Text>
      <TextInput style={styles.input} autoCapitalize="none" keyboardType="email-address"
        placeholder="Email" value={email} onChangeText={setEmail} />
      <TextInput style={styles.input} placeholder="Password" secureTextEntry
        value={password} onChangeText={setPassword} />
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <Pressable style={styles.button} onPress={() => void login()}>
        <Text style={styles.buttonText}>Sign in</Text>
      </Pressable>
      <Text style={styles.hint}>Register and verify your email using the Socirova website first.</Text>
    </SafeAreaView>
  );

  return (
    <SafeAreaView style={styles.root}>
      <View style={styles.header}>
        <Text style={styles.title}>Socirova</Text>
        <Pressable onPress={() => void logout()}><Text style={styles.link}>Log out</Text></Pressable>
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ maxHeight: 56 }}>
        {workspaces.map((w) => (
          <Pressable key={w.id}
            style={[styles.workspace, w.id === selected && styles.selected]}
            onPress={() => setSelected(w.id)}>
            <Text>{w.name}</Text>
          </Pressable>
        ))}
      </ScrollView>
      <View style={styles.tabs}>
        {(["home", "calendar", "accounts", "billing"] as const).map((item) => (
          <Pressable key={item} onPress={() => setTab(item)} style={styles.tab}>
            <Text style={{ fontWeight: item === tab ? "700" : "400" }}>{item}</Text>
          </Pressable>
        ))}
      </View>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {!selected ? <Text>Choose a workspace on the website to get started.</Text> : (
        <FlatList data={rows} keyExtractor={(_, i) => String(i)}
          ListEmptyComponent={<Text style={styles.hint}>No data available for this section.</Text>}
          renderItem={({ item }) => <Text style={styles.row}>{item}</Text>}
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: "#f8f6fc", padding: 18 },
  header: { flexDirection: "row", alignItems: "center", justifyContent: "space-between" },
  title: { fontSize: 28, fontWeight: "800", color: "#302348", marginBottom: 8 },
  subtitle: { fontSize: 16, color: "#6c5c82", marginBottom: 30 },
  input: { borderWidth: 1, borderColor: "#dbd4e9", backgroundColor: "#fff",
    borderRadius: 12, padding: 14, marginBottom: 12 },
  button: { backgroundColor: "#302348", padding: 15, borderRadius: 14, alignItems: "center" },
  buttonText: { color: "#fff", fontWeight: "700" },
  hint: { color: "#6c5c82", marginTop: 12, lineHeight: 22 },
  link: { color: "#6646a7", fontWeight: "700" },
  error: { color: "#b42318", marginBottom: 12 },
  workspace: { padding: 12, marginRight: 10, borderRadius: 12, backgroundColor: "#fff" },
  selected: { backgroundColor: "#dcd0ff" },
  tabs: { flexDirection: "row", justifyContent: "space-around", marginVertical: 20 },
  tab: { padding: 8 },
  row: { backgroundColor: "#fff", padding: 14, borderRadius: 12, marginBottom: 10, color: "#302348" },
});
