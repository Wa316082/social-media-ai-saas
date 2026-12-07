# Socirova React Native starter (Expo)

This is a real API-connected **starter**, not the completed mobile app.

1. Create an Expo SDK-compatible TypeScript project in a temporary directory:
   `npx create-expo-app@latest mobile --template blank-typescript`
2. Run `cd mobile && npx expo install expo-secure-store`.
3. Copy the `App.tsx` from this folder into your new Expo project.
4. In the Expo project, set `EXPO_PUBLIC_API_URL=https://YOUR_PUBLIC_API_HOST/api/v1`
   in `.env`. On a physical device, `127.0.0.1` points to the phone, NOT Laragon.
5. Run `npx expo start`; sign in with an email-verified customer account.

Includes: secure native token storage, login/logout, workspace selection, recent
posts, scheduled-post list, social-account summary, and subscription status.

Not included: push notifications, OAuth in-app browser flows, camera/media creation,
AI content editor, offline caching, mobile checkout and store publishing.
Payments must be verified on the server; never unlock access in the app based
on redirect URLs. Make a full Expo app and conduct device tests before launch.
