import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // 允许通过虚拟机 IP 访问 Next.js 开发服务器
  allowedDevOrigins: ["192.168.200.128"],
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
